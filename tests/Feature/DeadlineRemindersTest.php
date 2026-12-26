<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Notifications\SubscriptionLimitWarningNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DeadlineRemindersTest extends TestCase
{
    use DatabaseTransactions;

    private function company(array $attrs): Company
    {
        return Company::create($attrs + ['name' => 'Reminders '.uniqid(), 'slug' => 'reminders-'.uniqid(), 'is_active' => true, 'max_users' => 50, 'max_projects' => 50, 'billing_cycle' => 'monthly']);
    }

    private function person(Company $company, string $level, bool $active = true): User
    {
        return User::create(['name' => $level, 'email' => 'r_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => $level, 'is_active' => $active]);
    }

    public function test_only_an_active_company_admin_is_warned_and_only_once_a_day(): void
    {
        Notification::fake();
        $expired = $this->company(['subscription_expires_at' => now()->subDay()]);
        $member = $this->person($expired, 'member');
        $inactive = $this->person($expired, 'company_admin', false);
        $admin = $this->person($expired, 'company_admin');

        $healthy = $this->company(['subscription_expires_at' => now()->addYear()]);
        $healthyAdmin = $this->person($healthy, 'company_admin');

        $this->artisan('infrahub:deadline-reminders')->assertSuccessful();
        $this->artisan('infrahub:deadline-reminders')->assertSuccessful();

        Notification::assertSentToTimes($admin, SubscriptionLimitWarningNotification::class, 1);
        Notification::assertNotSentTo([$member, $inactive, $healthyAdmin], SubscriptionLimitWarningNotification::class);
    }

    public function test_the_admin_is_found_while_working_in_another_company(): void
    {
        Notification::fake();
        $expired = $this->company(['subscription_expires_at' => now()->subDay()]);
        $admin = $this->person($expired, 'company_admin');
        $other = $this->company(['subscription_expires_at' => now()->addYear()]);
        $admin->forceFill(['company_id' => $other->id])->saveQuietly();

        $this->artisan('infrahub:deadline-reminders')->assertSuccessful();

        Notification::assertSentToTimes($admin, SubscriptionLimitWarningNotification::class, 1);
    }

    public function test_every_scheduled_command_exists(): void
    {
        $known = array_keys(Artisan::all());
        $checked = 0;

        foreach (app(Schedule::class)->events() as $event) {
            if (preg_match('/artisan[\'"]?\s+(\S+)/', (string) $event->command, $m)) {
                $this->assertContains($m[1], $known, "Scheduled command {$m[1]} does not exist.");
                $checked++;
            }
        }

        $this->assertGreaterThan(10, $checked);
    }
}
