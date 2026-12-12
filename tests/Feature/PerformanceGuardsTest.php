<?php

namespace Tests\Feature;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Caching added for speed must never serve stale data, and the plan-limit
 * counts it relies on must be correct.
 */
class PerformanceGuardsTest extends TestCase
{
    use DatabaseTransactions;

    protected function user(Company $company, string $type = 'member'): User
    {
        return User::create(['name' => 'Perf', 'email' => 'perf_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => $type, 'is_active' => true]);
    }

    protected function company(array $attrs = []): Company
    {
        return Company::create(['name' => 'Perf '.uniqid(), 'slug' => 'perf-'.uniqid(), 'is_active' => true] + $attrs);
    }

    public function test_settings_are_read_from_cache_and_writes_take_effect_immediately(): void
    {
        $user = $this->user($this->company());

        Setting::setUserValue('filament_content_width', '5xl', 'ui', $user->id);
        $this->assertSame('5xl', Setting::getUserValue('filament_content_width', 'full', $user->id));

        // Repeat reads in the same request hit no database at all (once the
        // global map has been read, as every request does early on).
        Setting::getValue('app_name');
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        Setting::getUserValue('filament_content_width', 'full', $user->id);
        Setting::getUserValue('filament_navigation_style', 'top', $user->id);
        $this->assertSame(0, $queries);

        // A write is visible straight away (cache cleared).
        Setting::setUserValue('filament_content_width', 'full', 'ui', $user->id);
        $this->assertSame('full', Setting::getUserValue('filament_content_width', '7xl', $user->id));

        // Global settings: user value wins, global is the fallback.
        Setting::setValue('perf_global_flag', 'on');
        $this->assertSame('on', Setting::getValue('perf_global_flag'));
        $this->assertSame('on', Setting::getUserValue('perf_global_flag', null, $user->id));
        Setting::setValue('perf_global_flag', 'off');
        $this->assertSame('off', Setting::getValue('perf_global_flag'));
    }

    public function test_plan_user_limit_counts_the_companys_users(): void
    {
        $company = $this->company(['max_users' => 2]);

        $this->user($company);
        $this->assertSame(1, $company->fresh()->getCachedUserCount());
        $this->assertTrue($company->fresh()->canAddUser());

        $this->user($company);
        $this->assertSame(2, $company->fresh()->getCachedUserCount());
        $this->assertFalse($company->fresh()->canAddUser(), 'the user limit must be enforced');
    }

    public function test_project_count_is_exact_right_after_creating_a_project(): void
    {
        $company = $this->company(['max_projects' => 1]);
        $this->assertTrue($company->canAddProject());

        CdeProject::create(['company_id' => $company->id, 'name' => 'Only project', 'code' => 'P'.uniqid()]);

        $this->assertSame(1, $company->fresh()->getCachedProjectCount());
        $this->assertFalse($company->fresh()->canAddProject());
    }
}
