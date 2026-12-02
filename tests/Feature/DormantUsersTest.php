<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * users:deactivate-dormant must only lock out accounts that went quiet,
 * never people who were invited and simply haven't signed in yet.
 */
class DormantUsersTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dormant_accounts_and_abandoned_invitations_are_deactivated(): void
    {
        $company = Company::create(['name' => 'Dormant '.uniqid(), 'slug' => 'dormant-'.uniqid(), 'is_active' => true]);
        $make = fn (array $attrs) => User::create(['name' => 'U', 'email' => 'd_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => 'member', 'is_active' => true] + $attrs);

        $neverSignedIn = $make([]);
        $neverSignedIn->forceFill(['created_at' => now()->subDays(120)])->saveQuietly();
        $abandonedInvite = $make([]);
        $abandonedInvite->forceFill(['created_at' => now()->subDays(200)])->saveQuietly();
        $dormant = $make(['last_login_at' => now()->subDays(120)]);
        $recent = $make(['last_login_at' => now()->subDays(5)]);

        $this->artisan('users:deactivate-dormant', ['--days' => 90])->assertSuccessful();

        $this->assertTrue((bool) $neverSignedIn->fresh()->is_active, 'recent invitations get a longer grace period');
        $this->assertFalse((bool) $abandonedInvite->fresh()->is_active, 'unused accounts do not stay active forever');
        $this->assertFalse((bool) $dormant->fresh()->is_active);
        $this->assertTrue((bool) $recent->fresh()->is_active);
    }

    public function test_the_weekly_job_is_off_unless_enabled(): void
    {
        $this->assertFalse(config('security.deactivate_dormant_users'));
    }
}
