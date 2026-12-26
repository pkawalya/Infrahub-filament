<?php

namespace Tests\Feature;

use App\Filament\App\Pages\Auth\Login;
use App\Filament\App\Resources\CompanyUserResource\Pages\ListCompanyUsers;
use App\Mail\RecordNotificationMail;
use App\Mail\TemplatedMail;
use App\Models\Company;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\VerifyEmailAuthenticationNotification;
use App\Services\CompanyMembership;
use App\Services\InvitationService;
use App\Support\TrustedDevice;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** From invitation to signed in, and what is recorded on the way. */
class JoiningTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $admin;

    private User $new;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Cache::flush();
        $s = uniqid();
        $this->company = Company::create(['name' => "Join {$s}", 'slug' => "join-{$s}", 'is_active' => true, 'max_users' => 50, 'billing_cycle' => 'unlimited']);
        $this->admin = $this->person('company_admin', ['last_login_at' => now()]);
        $this->new = $this->person('member');
        DB::table('notifications')->where('notifiable_id', $this->admin->id)->delete();
    }

    private function person(string $level, array $more = []): User
    {
        $user = User::create(['name' => ucfirst($level), 'email' => uniqid($level).'@test.com', 'password' => 'Secret123', 'company_id' => $this->company->id, 'user_type' => $level, 'is_active' => true]);
        $user->forceFill($more)->saveQuietly();

        return $user->fresh();
    }

    private function invite(): UserInvitation
    {
        return app(InvitationService::class)->sendInvitation($this->new, null, $this->admin->id);
    }

    public function test_choosing_a_password_signs_the_person_in_and_tells_the_inviter(): void
    {
        $invitation = $this->invite();
        $this->assertTrue($invitation->expires_at->gt(now()->addDays(29)));

        $this->get("/invitation/accept/{$invitation->token}")->assertOk()->assertSee('Choose a strong password');
        $this->post("/invitation/accept/{$invitation->token}", ['password' => 'Fresh1234', 'password_confirmation' => 'Fresh1234'])->assertRedirect();

        $this->assertAuthenticatedAs($this->new);
        $this->assertNotNull($this->new->fresh()->last_login_at, 'the sign-in is recorded');
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertStringContainsString('joined', $this->admin->notifications()->first()->data['title']);

        auth()->logout();
        $this->get("/invitation/accept/{$invitation->token}")->assertOk()->assertSee('already joined')->assertDontSee('Send me a new link');
        $this->post("/invitation/accept/{$invitation->token}", ['password' => 'Other1234', 'password_confirmation' => 'Other1234']);
        $this->assertGuest();
    }

    public function test_an_expired_link_can_be_renewed_by_its_holder_only_while_wanted(): void
    {
        $old = $this->invite();
        $old->forceFill(['expires_at' => now()->subDay(), 'created_at' => now()->subDays(31)])->save();

        $this->get("/invitation/accept/{$old->token}")->assertSee('Send me a new link');
        $this->post("/invitation/renew/{$old->token}")->assertRedirect();
        $this->post("/invitation/renew/{$old->token}")->assertRedirect();
        $this->assertSame(1, UserInvitation::where('user_id', $this->new->id)->valid()->count());
        $this->assertSame(2, UserInvitation::where('user_id', $this->new->id)->count(), 'the second click sends nothing');

        $this->get("/invitation/accept/{$old->token}")->assertSee('Check your inbox');
        $this->get('/invitation/accept/unknown')->assertOk()->assertSee('no longer works');

        app(CompanyMembership::class)->revoke($this->new, $this->company->id);
        $this->assertSame(0, UserInvitation::where('user_id', $this->new->id)->valid()->count(), 'removed people cannot use their link');
        $this->get("/invitation/accept/{$old->token}")->assertDontSee('Send me a new link');
    }

    public function test_reminders_go_out_twice_at_most_and_not_to_people_who_joined(): void
    {
        $invitation = $this->invite();
        $joined = $this->person('member', ['password_changed_at' => now()]);
        $other = app(InvitationService::class)->sendInvitation($joined, null, $this->admin->id);
        $reminders = fn () => Mail::sent(RecordNotificationMail::class, fn ($m) => str_starts_with($m->heading, 'Reminder') && $m->hasTo($this->new->email))->count();

        $this->artisan('invitations:remind');
        $this->assertSame(0, $reminders());
        foreach ([3 => 1, 4 => 1, 10 => 2, 20 => 2] as $day => $expected) {
            $this->travelTo($invitation->created_at->copy()->addDays($day)->addHour());
            $this->artisan('invitations:remind');
            $this->assertSame($expected, $reminders(), "day {$day}");
        }
        $this->assertSame(0, (int) $other->fresh()->reminders_sent);
    }

    public function test_failed_sign_ins_are_recorded_and_never_lock_the_account(): void
    {
        foreach (range(1, 8) as $i) {
            event(new \Illuminate\Auth\Events\Failed('web', $this->new, ['email' => $this->new->email, 'password' => 'x']));
        }
        $this->assertTrue((bool) $this->new->fresh()->is_active);
        $this->assertSame(8, DB::table('login_activities')->where('email', $this->new->email)->where('status', 'failed')->count());
    }

    public function test_a_trusted_device_skips_the_code_until_the_password_changes(): void
    {
        Notification::fake();
        Filament::setCurrentPanel('app');
        $user = $this->person('member', ['last_login_at' => now()]);
        $signIn = fn () => Livewire::test(Login::class)->set('data.email', $user->email)->set('data.password', 'Secret123')->call('authenticate');

        $page = $signIn();
        $this->assertGuest();
        $code = null;
        Notification::assertSentTo($user, VerifyEmailAuthenticationNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });
        $page->set('data.multiFactor.email_code.code', $code)->set('data.multiFactor.email_code.remember_device', true)->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $cookie = \Illuminate\Support\Facades\Cookie::queued(TrustedDevice::name($user));
        $this->assertNotNull($cookie);

        $request = fn (string $value) => request()->cookies->set(TrustedDevice::name($user), $value);
        $request($cookie->getValue());
        $this->assertTrue(TrustedDevice::trusts($user->fresh()));
        $request('9999999999|'.explode('|', $cookie->getValue())[1]);
        $this->assertFalse(TrustedDevice::trusts($user->fresh()), 'the date cannot be changed');
        $request($cookie->getValue());
        $this->travel(31)->days();
        $this->assertFalse(TrustedDevice::trusts($user->fresh()));
        $this->travelBack();
        $user->fresh()->update(['password' => 'Changed123']);
        $this->assertFalse(TrustedDevice::trusts($user->fresh()));
        $admin = $this->person('member');
        $admin->forceFill(['user_type' => 'super_admin'])->saveQuietly();
        $this->assertFalse(TrustedDevice::trusts($admin));
    }

    public function test_a_device_is_not_trusted_without_a_code(): void
    {
        Filament::setCurrentPanel('app');
        $user = $this->person('member', ['bypass_2fa' => true]);
        Livewire::test(Login::class)->set('data.email', $user->email)->set('data.password', 'Secret123')
            ->set('data.multiFactor.email_code.remember_device', true)->call('authenticate');

        $this->assertAuthenticatedAs($user);
        $this->assertNull(\Illuminate\Support\Facades\Cookie::queued(TrustedDevice::name($user)));
    }

    public function test_a_code_only_opens_the_account_it_was_sent_to(): void
    {
        foreach (['app' => Login::class, 'admin' => \App\Filament\Admin\Pages\Auth\Login::class] as $panel => $login) {
            Notification::fake();
            Filament::setCurrentPanel($panel);
            [$victim, $attacker] = [$this->person('member'), $this->person('member')];
            if ($panel === 'admin') {
                collect([$victim, $attacker])->each(fn (User $user) => $user->forceFill(['user_type' => 'super_admin'])->saveQuietly());
            }
            $start = fn (User $user) => Livewire::test($login)->set('data.email', $user->email)->set('data.password', 'Secret123')->call('authenticate');
            $codeOf = function (User $user): string {
                $code = '';
                Notification::assertSentTo($user, VerifyEmailAuthenticationNotification::class, function ($n) use (&$code) {
                    $code = $n->code;

                    return true;
                });

                return $code;
            };

            $page = $start($victim);
            $start($attacker);
            $page->set('data.multiFactor.email_code.code', $codeOf($attacker))->set('data.multiFactor.email_code.remember_device', true)->call('authenticate');
            $this->assertGuest(null);
            $this->assertNull(\Illuminate\Support\Facades\Cookie::queued(TrustedDevice::name($victim)));

            // Their own code still works.
            $page = $start($attacker);
            $page->set('data.multiFactor.email_code.code', $codeOf($attacker))->call('authenticate')->assertHasNoErrors();
            $this->assertAuthenticatedAs($attacker);
            auth()->logout();
        }
    }

    public function test_trust_is_not_renewed_when_the_code_step_disappears(): void
    {
        Notification::fake();
        Filament::setCurrentPanel('app');
        $user = $this->person('member');
        $page = Livewire::test(Login::class)->set('data.email', $user->email)->set('data.password', 'Secret123')->call('authenticate');
        $this->assertGuest();

        // Codes are switched off for the person between the two steps: no code is checked.
        $user->forceFill(['bypass_2fa' => true])->saveQuietly();
        $page->set('data.multiFactor.email_code.remember_device', true)->call('authenticate');
        $this->assertNull(\Illuminate\Support\Facades\Cookie::queued(TrustedDevice::name($user)));
    }

    public function test_a_link_sent_to_an_old_address_stops_working(): void
    {
        foreach ([true, false] as $withEvents) {
            $invitation = $this->invite();
            $this->new->forceFill(['email' => uniqid('moved').'@test.com']);
            $withEvents ? $this->new->save() : $this->new->saveQuietly();

            $this->get("/invitation/accept/{$invitation->token}")->assertDontSee('Choose a strong password')->assertDontSee('Send me a new link');
            $this->post("/invitation/accept/{$invitation->token}", ['password' => 'Fresh1234', 'password_confirmation' => 'Fresh1234']);
            $this->assertGuest();
        }
    }

    public function test_the_people_list_shows_who_has_not_joined_and_resends_in_one_go(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('app');

        Livewire::test(ListCompanyUsers::class)->assertSee('Link expired')->assertSee('Joined')
            ->callAction('resendAll')->assertSee('Invited');
        $this->assertSame(1, UserInvitation::where('user_id', $this->new->id)->valid()->count());
        $this->assertSame(0, UserInvitation::where('user_id', $this->admin->id)->count());
    }

    public function test_every_email_has_the_logo_and_no_unfilled_placeholders(): void
    {
        $this->seed(\Database\Seeders\EmailTemplateSeeder::class);
        foreach (\App\Models\EmailTemplate::withoutGlobalScopes()->whereNull('company_id')->get() as $template) {
            $html = (new TemplatedMail($template, ['user_name' => 'Ann', 'action_url' => 'https://example.test/a']))->render();
            $this->assertStringContainsString('/logo/infrahub-logo-new.png', $html, $template->slug);
            $this->assertStringNotContainsString('{{', $html, $template->slug);
            $this->assertStringNotContainsString('gradient', $html, $template->slug);
            $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}]/u', $html, $template->slug);
        }
        $this->assertStringContainsString('infrahub-logo-new.png', (string) (new \Illuminate\Notifications\Messages\MailMessage)->line('x')->render());
        foreach (glob(resource_path('views/emails/{*,auth/*}.blade.php'), GLOB_BRACE) as $file) {
            $this->assertStringContainsString("@extends('emails.layouts.brand')", file_get_contents($file), $file);
        }
    }
}
