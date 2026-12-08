<?php

namespace Tests\Feature;

use App\Filament\App\Pages\ProjectStandardsPage;
use App\Filament\App\Resources\CdeProjectResource\Pages\DataHealthPage;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectObligation;
use App\Models\ProjectObligationItem;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\User;
use App\Services\Obligations\ObligationTracker;
use App\Services\ProjectStandards;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Company project standards (and project overrides) change real behaviour. */
class ProjectStandardsTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $company;

    protected User $admin;

    protected CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create(['name' => "Std {$s}", 'slug' => "std-{$s}", 'is_active' => true]);
        $this->admin = User::create(['name' => 'Admin', 'email' => "std_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Dam', 'code' => "DM{$s}", 'status' => 'active']);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('app');
    }

    protected function save(array $changes): void
    {
        $service = app(ProjectStandards::class);
        $service->saveCompany($this->company, array_replace($service->company($this->company), $changes));
        $this->company->refresh();
    }

    protected function rfi(): Rfi
    {
        return Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-'.uniqid(), 'subject' => 'Rebar spacing', 'question' => '?', 'priority' => 'medium', 'raised_by' => $this->admin->id, 'status' => 'open']);
    }

    public function test_contract_time_limits_set_default_due_dates_and_projects_can_override(): void
    {
        $this->save(['time_limits' => ['rfi_response' => 10] + ProjectStandards::defaults()['time_limits']]);
        $this->assertSame(now()->addDays(10)->toDateString(), $this->rfi()->due_date->toDateString());

        $this->project->update(['standards' => ['contract_form' => 'nec4_ecc']]); // NEC4 preset: 14
        $this->assertSame(now()->addDays(14)->toDateString(), $this->rfi()->due_date->toDateString());

        // A due date someone typed is kept.
        $typed = Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-'.uniqid(), 'subject' => 'x', 'question' => '?', 'priority' => 'low', 'raised_by' => $this->admin->id, 'status' => 'open', 'due_date' => '2030-01-01']);
        $this->assertSame('2030-01-01', $typed->due_date->toDateString());
    }

    public function test_working_days_and_public_holidays_shape_daily_requirements(): void
    {
        $this->save(['working_days' => [1, 2, 3, 4, 5], 'holidays' => [['date' => '2025-12-02', 'name' => 'Founders Day']]]);
        $o = ProjectObligation::create(['cde_project_id' => $this->project->id, 'record_type' => 'daily_diary', 'frequency' => 'daily', 'weekdays' => null, 'grace_days' => 1, 'starts_on' => '2025-12-01']);

        app(ObligationTracker::class)->sync($this->project, CarbonImmutable::parse('2025-12-09'));
        $items = ProjectObligationItem::where('project_obligation_id', $o->id)->get()->keyBy(fn ($i) => $i->period_start->toDateString());

        $this->assertArrayNotHasKey('2025-12-06', $items->all(), 'Saturday is not a working day for this company');
        $this->assertSame('waived', $items['2025-12-02']->status);
        $this->assertSame('Public holiday: Founders Day', $items['2025-12-02']->waived_reason);
        $this->assertSame('missed', $items['2025-12-03']->status);
    }

    public function test_standard_setup_follows_the_company_template(): void
    {
        $template = ProjectStandards::defaults()['records_template'];
        $template['toolbox_talk']['enabled'] = false;
        $template['daily_diary']['grace_days'] = 2;
        $this->save(['records_template' => $template]);
        ProjectParty::create(['cde_project_id' => $this->project->id, 'name' => 'Builder', 'role' => 'main_contractor']);

        Livewire::test(DataHealthPage::class, ['record' => $this->project->getRouteKey()])->callAction('standardSetup');

        $types = ProjectObligation::where('cde_project_id', $this->project->id)->pluck('grace_days', 'record_type');
        $this->assertArrayNotHasKey('toolbox_talk', $types->all());
        $this->assertSame(2, (int) $types['daily_diary']);
    }

    public function test_missed_record_notifications_can_be_switched_off(): void
    {
        $this->save(['notify_missed' => false]);
        $member = User::create(['name' => 'Eng', 'email' => 'eng_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $member->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        ProjectObligation::create(['cde_project_id' => $this->project->id, 'record_type' => 'daily_diary', 'frequency' => 'daily', 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'grace_days' => 0, 'starts_on' => now()->subDays(3)->toDateString()]);

        app(ObligationTracker::class)->sync($this->project);

        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $member->id)->count());
    }

    public function test_iso_19650_role_names(): void
    {
        $this->assertSame('Client', app(ProjectStandards::class)->roleLabel('client', $this->company));
        $this->save(['role_labels' => 'iso19650']);
        $this->assertSame('Appointing party (client)', app(ProjectStandards::class)->roleLabel('client', $this->company));
    }

    public function test_settings_page_saves_and_choosing_a_contract_fills_its_limits(): void
    {
        Livewire::test(ProjectStandardsPage::class)
            ->assertOk()
            ->set('data.contract_form', 'fidic_red_2017')
            ->assertSet('data.time_limits.determination', 42)
            ->call('save');

        $saved = app(ProjectStandards::class)->company($this->company->fresh());
        $this->assertSame('fidic_red_2017', $saved['contract_form']);
        $this->assertSame(42, $saved['time_limits']['determination']);
    }

    public function test_only_company_admins_can_open_project_standards(): void
    {
        $member = User::create(['name' => 'M', 'email' => 'm_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $this->actingAs($member);

        $this->assertFalse(ProjectStandardsPage::canAccess());
    }
}
