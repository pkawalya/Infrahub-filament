<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\DataHealthPage;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectObligation;
use App\Models\ProjectObligationItem;
use App\Models\ProjectParty;
use App\Models\User;
use App\Services\Obligations\ObligationTracker;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Required records: every expected diary/inspection/certificate is either
 * recorded (on time or late), missing (named, dated, owned) or waived.
 */
class ProjectObligationsTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $company;

    protected User $admin;

    protected User $siteEngineer;

    protected CdeProject $project;

    protected ProjectParty $contractor;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create(['name' => "Obl {$s}", 'slug' => "obl-{$s}", 'is_active' => true]);
        $this->admin = User::create(['name' => 'Admin', 'email' => "obl_a_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $this->siteEngineer = User::create(['name' => 'Site Engineer', 'email' => "obl_e_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Ring road', 'code' => "RR{$s}", 'status' => 'active']);
        foreach (array_keys(\App\Models\Module::$availableModules) as $code) {
            $this->company->enableModule($code);
            $this->project->enableModule($code);
        }

        $this->actingAs($this->admin);
        $this->contractor = ProjectParty::create(['cde_project_id' => $this->project->id, 'name' => 'Kolin Construction', 'role' => 'main_contractor']);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $this->siteEngineer->id, 'role' => 'engineer', 'project_party_id' => $this->contractor->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function diary(string $date, ?string $enteredAt = null): void
    {
        DB::table('daily_site_diaries')->insert(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'diary_date' => $date, 'prepared_by' => $this->siteEngineer->id, 'created_at' => $enteredAt ?? "{$date} 17:00:00", 'updated_at' => now()]);
    }

    protected function requireDiary(string $from): ProjectObligation
    {
        return ProjectObligation::create(['cde_project_id' => $this->project->id, 'project_party_id' => $this->contractor->id, 'record_type' => 'daily_diary', 'frequency' => 'daily', 'weekdays' => [1, 2, 3, 4, 5, 6], 'grace_days' => 1, 'starts_on' => $from]);
    }

    protected function items(ProjectObligation $o)
    {
        return ProjectObligationItem::where('project_obligation_id', $o->id)->orderBy('period_start')->get()->keyBy(fn ($i) => $i->period_start->toDateString());
    }

    public function test_each_working_day_is_recorded_missing_or_still_due(): void
    {
        // Mon 1 Dec 2025 … Mon 8 Dec 2025 (Sunday 7 Dec is not a working day).
        $o = $this->requireDiary('2025-12-01');
        $this->diary('2025-12-01');                        // on time
        $this->diary('2025-12-02', '2025-12-05 09:00:00'); // entered 3 days later → late
        $this->diary('2025-12-04');

        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-08'));
        $items = $this->items($o);

        $this->assertCount(7, $items, 'Mon–Sat + Mon; Sunday not expected');
        $this->assertArrayNotHasKey('2025-12-07', $items->all());
        $this->assertSame('met', $items['2025-12-01']->status);
        $this->assertFalse($items['2025-12-01']->met_late);
        $this->assertTrue($items['2025-12-02']->met_late, 'backdated entry shows as late');
        $this->assertSame('missed', $items['2025-12-03']->status);
        $this->assertSame('missed', $items['2025-12-05']->status);
        $this->assertSame('due', $items['2025-12-08']->status, 'today is within its grace period');
    }

    public function test_a_missing_record_added_later_becomes_recorded_late(): void
    {
        $o = $this->requireDiary('2025-12-01');
        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-04'));
        $this->assertSame('missed', $this->items($o)['2025-12-01']->status);

        $this->diary('2025-12-01', '2025-12-04 10:00:00');
        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-04'));

        $item = $this->items($o)['2025-12-01'];
        $this->assertSame('met', $item->status);
        $this->assertTrue($item->met_late);
    }

    public function test_weekly_and_monthly_periods(): void
    {
        $inspection = ProjectObligation::create(['cde_project_id' => $this->project->id, 'record_type' => 'safety_inspection', 'frequency' => 'weekly', 'grace_days' => 2, 'starts_on' => '2025-12-01']);
        DB::table('safety_inspections')->insert(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'inspection_number' => 'SI-1', 'title' => 'Weekly walk', 'scheduled_date' => '2025-12-03', 'completed_date' => '2025-12-03', 'created_at' => '2025-12-03 12:00:00', 'updated_at' => now()]);

        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-17'));
        $items = $this->items($inspection);

        $this->assertSame('2025-12-07', $items['2025-12-01']->period_end->toDateString());
        $this->assertSame('met', $items['2025-12-01']->status);
        $this->assertSame('missed', $items['2025-12-08']->status);
        $this->assertSame('due', $items['2025-12-15']->status);
    }

    public function test_waived_periods_stay_waived(): void
    {
        $o = $this->requireDiary('2025-12-01');
        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-03'));
        $this->items($o)['2025-12-01']->update(['status' => 'waived', 'waived_reason' => 'Public holiday']);

        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-05'));

        $this->assertSame('waived', $this->items($o)['2025-12-01']->status);
    }

    public function test_the_responsible_party_is_told_once(): void
    {
        $o = $this->requireDiary(now()->subDays(3)->toDateString());

        app(ObligationTracker::class)->sync($this->project);
        app(ObligationTracker::class)->sync($this->project);

        $notes = DB::table('notifications')->where('notifiable_id', $this->siteEngineer->id)->get();
        $this->assertGreaterThan(0, $notes->count());
        $this->assertCount(1, $notes->filter(fn ($n) => str_contains($n->data, 'Missing Daily site diary')), 'one notification, not one per run');
        $this->assertTrue(ProjectObligationItem::where('project_obligation_id', $o->id)->where('status', 'missed')->whereNull('missed_notified_at')->doesntExist());
    }

    public function test_summary_scores_completeness_by_party(): void
    {
        $o = $this->requireDiary('2025-12-01');
        $this->diary('2025-12-01');
        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-04'));

        $s = app(ObligationTracker::class)->summary($this->project, 30, CarbonImmutable::parse('2025-12-04'));

        // Mon met; Tue missed; Wed–Thu still due (grace) → 1 of 2 assessed.
        $this->assertSame(50, $s['completeness']);
        $this->assertSame(1, $s['by_party']['Kolin Construction']['missed']);
    }

    public function test_data_health_page_renders_and_standard_setup_adds_requirements(): void
    {
        Filament::setCurrentPanel('app');

        Livewire::test(DataHealthPage::class, ['record' => $this->project->getRouteKey()])
            ->assertOk()
            ->assertSee('Kolin Construction')
            ->callAction('standardSetup');

        $required = ProjectObligation::where('cde_project_id', $this->project->id)->pluck('project_party_id', 'record_type');
        $this->assertArrayHasKey('daily_diary', $required->all());
        $this->assertSame($this->contractor->id, (int) $required['daily_diary'], 'assigned to the contractor');
    }

    public function test_parties_belong_to_their_company(): void
    {
        $other = Company::create(['name' => 'Other '.uniqid(), 'slug' => 'oth-'.uniqid(), 'is_active' => true]);
        $outsider = User::create(['name' => 'Out', 'email' => 'out_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $other->id, 'user_type' => 'company_admin', 'is_active' => true]);

        $this->actingAs($outsider);
        $this->assertNull(ProjectParty::find($this->contractor->id));
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        ProjectParty::create(['cde_project_id' => $this->project->id, 'name' => 'Sneaky', 'role' => 'other']);
    }
}
