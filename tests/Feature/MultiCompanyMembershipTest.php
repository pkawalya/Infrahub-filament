<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\CompanyUserResource;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\CompanyMembership;
use App\Services\TeamInvitations;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * One email, one account, many companies — each with its own access level,
 * roles and projects; one invite flow for everything.
 */
class MultiCompanyMembershipTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $a;

    protected Company $b;

    protected User $adminA;

    protected CdeProject $projectA;

    protected CdeProject $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['company_admin', 'manager', 'technician', 'member', 'panel_user'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'company_id' => null]);
        }

        $s = uniqid();
        $this->a = Company::create(['name' => "Alpha {$s}", 'slug' => "alpha-{$s}", 'is_active' => true, 'max_users' => 50]);
        $this->b = Company::create(['name' => "Beta {$s}", 'slug' => "beta-{$s}", 'is_active' => true, 'max_users' => 50]);
        $this->adminA = $this->person($this->a, 'company_admin');
        $this->projectA = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->a->id, 'name' => 'Alpha bridge', 'code' => "AB{$s}", 'status' => 'active']);
        $this->projectB = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->b->id, 'name' => 'Beta tower', 'code' => "BT{$s}", 'status' => 'active']);
        Filament::setCurrentPanel('app');
    }

    protected function person(Company $company, string $level): User
    {
        return User::create(['name' => ucfirst($level).' '.uniqid(), 'email' => 'p_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => $level, 'is_active' => true]);
    }

    protected function invite(array $emails, string $level = 'member', array $projects = []): array
    {
        $this->actingAs($this->adminA);

        return app(TeamInvitations::class)->invite($this->a, array_map(fn ($e) => ['email' => $e], $emails), $level, $projects, $this->adminA);
    }

    public function test_an_existing_account_from_another_company_is_added_and_keeps_its_company(): void
    {
        $consultant = $this->person($this->b, 'manager');

        $result = $this->invite([$consultant->email], 'member', [$this->projectA->id => 'engineer']);

        $this->assertSame([$consultant->email], $result['added']);
        $consultant->refresh();
        $this->assertSame($this->b->id, (int) $consultant->company_id, 'still working in their own company');
        $this->assertSame('manager', $consultant->user_type, 'level in their own company unchanged');
        $this->assertTrue(DB::table('company_user')->where(['company_id' => $this->a->id, 'user_id' => $consultant->id, 'is_active' => true])->exists());
        $this->assertSame('engineer', DB::table('cde_project_members')->where(['cde_project_id' => $this->projectA->id, 'user_id' => $consultant->id])->value('role'));
        $this->assertSame(1, User::where('email', $consultant->email)->count(), 'one account, not a duplicate');
    }

    public function test_switching_company_applies_that_companys_level_roles_and_projects(): void
    {
        $consultant = $this->person($this->b, 'manager');
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->projectB->id, 'user_id' => $consultant->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->invite([$consultant->email], 'member', [$this->projectA->id => 'engineer']);

        $this->assertTrue($consultant->fresh()->hasRole('manager'));

        $this->assertTrue(app(CompanyMembership::class)->switchTo($consultant->fresh(), $this->a->id));
        $consultant = $consultant->fresh();
        $this->actingAs($consultant);

        $this->assertSame('member', $consultant->user_type);
        $this->assertFalse($consultant->hasRole('manager'), 'Beta\'s manager role must not carry into Alpha');
        $this->assertTrue($consultant->hasRole('member'));
        $visible = CdeProjectResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($this->projectA->id, $visible);
        $this->assertNotContains($this->projectB->id, $visible);

        // And back: Beta's level is restored.
        app(CompanyMembership::class)->switchTo($consultant, $this->b->id);
        $this->assertSame('manager', $consultant->fresh()->user_type);
        $this->assertTrue($consultant->fresh()->hasRole('manager'));
    }

    public function test_a_new_email_gets_an_account_and_a_set_your_password_invitation(): void
    {
        $result = $this->invite(['Newbie@Example.com'], 'technician', [$this->projectA->id => 'supervisor']);

        $this->assertSame(['newbie@example.com'], $result['invited']);
        $user = User::where('email', 'newbie@example.com')->firstOrFail();
        $this->assertSame($this->a->id, (int) $user->company_id);
        $this->assertSame('technician', $user->user_type);
        $this->assertTrue(UserInvitation::where('user_id', $user->id)->exists(), 'link to choose a password');
        $this->assertSame('supervisor', DB::table('cde_project_members')->where('user_id', $user->id)->value('role'));
    }

    public function test_existing_members_keep_their_level_and_only_gain_projects(): void
    {
        $engineer = $this->person($this->a, 'manager');

        $result = $this->invite([$engineer->email], 'member', [$this->projectA->id => 'member']);

        $this->assertSame([$engineer->email], $result['updated']);
        $this->assertSame('manager', $engineer->fresh()->user_type);
    }

    public function test_the_user_limit_counts_memberships(): void
    {
        $this->a->update(['max_users' => 1]); // admin already uses the seat
        $outsider = $this->person($this->b, 'member');

        $result = $this->invite(['fresh@example.com', $outsider->email]);

        $this->assertCount(2, $result['skipped']);
        $this->assertFalse(User::where('email', 'fresh@example.com')->exists());
    }

    public function test_removing_someone_only_affects_this_company(): void
    {
        $consultant = $this->person($this->b, 'manager');
        $this->invite([$consultant->email], 'member', [$this->projectA->id => 'member']);
        app(CompanyMembership::class)->switchTo($consultant->fresh(), $this->a->id);

        app(CompanyMembership::class)->revoke($consultant->fresh(), $this->a->id);

        $consultant = $consultant->fresh();
        $this->assertSame($this->b->id, (int) $consultant->company_id, 'moved back to a company they still belong to');
        $this->assertSame('manager', $consultant->user_type);
        $this->assertFalse(DB::table('cde_project_members')->where(['cde_project_id' => $this->projectA->id, 'user_id' => $consultant->id])->exists());
        $this->assertTrue((bool) $consultant->is_active, 'account itself untouched');
    }

    public function test_cannot_switch_into_a_company_you_do_not_belong_to(): void
    {
        $person = $this->person($this->b, 'member');

        $this->actingAs($person)->post(route('company.switch', $this->a->id))->assertForbidden(); // /app/* 404s render as 403
        $this->assertSame($this->b->id, (int) $person->fresh()->company_id);
    }

    public function test_users_page_lists_members_working_elsewhere_but_not_strangers(): void
    {
        $consultant = $this->person($this->b, 'manager');
        $stranger = $this->person($this->b, 'member');
        $this->invite([$consultant->email]);

        $this->actingAs($this->adminA);
        $ids = CompanyUserResource::getEloquentQuery()->pluck('users.id')->all();

        $this->assertContains($consultant->id, $ids);
        $this->assertNotContains($stranger->id, $ids);
        $this->assertSame('member', CompanyUserResource::getEloquentQuery()->find($consultant->id)->company_level);
    }

    public function test_an_admin_cannot_change_the_identity_of_a_shared_account(): void
    {
        $consultant = $this->person($this->b, 'manager');
        $this->invite([$consultant->email]);
        $originalEmail = $consultant->email;

        $this->actingAs($this->adminA);
        \Livewire\Livewire::test(CompanyUserResource\Pages\EditCompanyUser::class, ['record' => $consultant->getRouteKey()])
            ->set('data.email', 'hijack@evil.test')
            ->set('data.company_level', 'technician')
            ->call('save');

        $consultant->refresh();
        $this->assertSame($originalEmail, $consultant->email, 'shared identity is the person\'s own');
        $this->assertSame('technician', DB::table('company_user')->where(['company_id' => $this->a->id, 'user_id' => $consultant->id])->value('user_type'));
        $this->assertSame('manager', $consultant->user_type, 'their level in Beta is untouched');
    }

    public function test_company_admins_working_elsewhere_still_get_their_companys_notifications(): void
    {
        $adminElsewhere = $this->person($this->b, 'member');
        app(CompanyMembership::class)->grant($adminElsewhere, $this->a, 'company_admin');

        $recipients = User::hasLevelIn($this->a->id, ['company_admin'])->pluck('id')->all();

        $this->assertContains($adminElsewhere->id, $recipients);
        $this->assertContains($this->adminA->id, $recipients);
    }

    public function test_invite_parser_accepts_names_and_mixed_separators(): void
    {
        $people = \App\Filament\App\Support\InvitePeopleAction::parse("Jane Doe <JANE@x.com>, sam@y.org\nnot-an-email; sam@y.org");

        $this->assertSame([['email' => 'jane@x.com', 'name' => 'Jane Doe'], ['email' => 'sam@y.org', 'name' => null]], $people);
    }
}
