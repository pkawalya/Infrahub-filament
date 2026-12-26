<?php

namespace Tests\Feature;

use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Expense;
use App\Models\Milestone;
use App\Models\Task;
use App\Models\User;
use App\Services\MsProjectService;
use App\Services\Scheduling\EvmService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EvmServiceTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $user;

    private CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create([
            'name' => "EVM Co {$s}",
            'slug' => "evm-co-{$s}",
            'is_active' => true,
        ]);

        $this->user = User::create([
            'name' => 'Lead Planner',
            'email' => "planner-{$s}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->company->id,
            'user_type' => 'manager',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Highway Corridor Phase 1',
            'code' => 'HWY-01',
            'status' => 'active',
            'budget' => 100000.00,
            'currency' => 'USD',
        ]);

        $this->actingAs($this->user);
    }

    public function test_computes_core_evm_metrics_accurately(): void
    {
        $asOf = Carbon::parse('2026-06-15');

        // Task 1: fully scheduled before asOf (planned 100%), actually 100% done (weight 1)
        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Site Clearing',
            'status' => 'done',
            'progress_percent' => 100,
            'start_date' => '2026-05-01',
            'due_date' => '2026-06-01',
            'created_by' => $this->user->id,
        ]);

        // Task 2: halfway through schedule as of 2026-06-15 (June 5 -> June 25 = 20d, elapsed 10d = 50%), actually 20% done (weight 1)
        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Subgrade Compaction',
            'status' => 'in_progress',
            'progress_percent' => 20,
            'start_date' => '2026-06-05',
            'due_date' => '2026-06-25',
            'created_by' => $this->user->id,
        ]);

        // Expected ratios:
        // Planned = (1.0 + 0.5) / 2 = 0.75 => PV = 75,000.00
        // Earned  = (1.0 + 0.2) / 2 = 0.60 => EV = 60,000.00

        // Actual Cost: BOQ actual_cost (50,000) + approved expense (15,000) + paid expense (10,000) = 75,000
        // Pending and rejected expenses must NOT be counted in AC.
        $boq = Boq::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'boq_number' => 'BOQ-'.uniqid(),
            'name' => 'Earthworks BOQ',
            'status' => 'approved',
            'total_value' => 90000,
            'created_by' => $this->user->id,
        ]);

        BoqItem::create([
            'boq_id' => $boq->id,
            'description' => 'Excavation',
            'unit' => 'm3',
            'quantity' => 1000,
            'unit_rate' => 90,
            'amount' => 90000,
            'actual_cost' => 50000,
            'category' => 'labor',
        ]);

        Expense::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Survey Equipment Rental',
            'amount' => 15000,
            'expense_date' => '2026-06-01',
            'status' => 'approved',
            'recorded_by' => $this->user->id,
        ]);

        Expense::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Fuel Supply',
            'amount' => 10000,
            'expense_date' => '2026-06-10',
            'status' => 'paid',
            'recorded_by' => $this->user->id,
        ]);

        Expense::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Unapproved Claim',
            'amount' => 99999,
            'expense_date' => '2026-06-12',
            'status' => 'pending',
            'recorded_by' => $this->user->id,
        ]);

        $metrics = app(EvmService::class)->calculate($this->project, $asOf);

        // SPI = 60,000 / 75,000 = 0.80
        // CPI = 60,000 / 75,000 = 0.80
        // EAC = 100,000 / 0.80 = 125,000.00
        // ETC = 125,000 - 75,000 = 50,000.00
        // VAC = 100,000 - 125,000 = -25,000.00
        $this->assertSame(100000.0, $metrics['bac']);
        $this->assertSame(75000.0, $metrics['pv']);
        $this->assertSame(60000.0, $metrics['ev']);
        $this->assertSame(75000.0, $metrics['ac']);
        $this->assertSame(-15000.0, $metrics['sv']);
        $this->assertSame(-15000.0, $metrics['cv']);
        $this->assertSame(0.8, $metrics['spi']);
        $this->assertSame(0.8, $metrics['cpi']);
        $this->assertSame(125000.0, $metrics['eac']);
        $this->assertSame(50000.0, $metrics['etc']);
        $this->assertSame(-25000.0, $metrics['vac']);
        $this->assertSame(75.0, $metrics['planned_percent']);
        $this->assertSame(60.0, $metrics['earned_percent']);
        $this->assertSame('critical', $metrics['health']);
    }

    public function test_falls_back_to_boq_total_for_bac_and_tracks_overdue_and_slipping_milestones(): void
    {
        $asOf = Carbon::parse('2026-07-10');

        $project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Substation Upgrade',
            'code' => 'SUB-02',
            'status' => 'active',
            'budget' => null,
        ]);

        Boq::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $project->id,
            'boq_number' => 'BOQ-'.uniqid(),
            'name' => 'Switchgear BOQ',
            'status' => 'approved',
            'total_value' => 200000.00,
            'created_by' => $this->user->id,
        ]);

        // Summary task should be excluded when leaf tasks exist
        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $project->id,
            'title' => 'Phase 1 Summary',
            'is_summary' => true,
            'status' => 'in_progress',
            'progress_percent' => 10,
            'start_date' => '2026-06-01',
            'due_date' => '2026-08-01',
            'created_by' => $this->user->id,
        ]);

        // Leaf task 1: on schedule & done
        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $project->id,
            'title' => 'Foundation Pour',
            'status' => 'done',
            'progress_percent' => 100,
            'start_date' => '2026-06-01',
            'due_date' => '2026-06-20',
            'created_by' => $this->user->id,
        ]);

        // Leaf task 2: overdue (due before asOf, not done)
        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $project->id,
            'title' => 'Transformer Delivery',
            'status' => 'in_progress',
            'progress_percent' => 80,
            'start_date' => '2026-06-15',
            'due_date' => '2026-07-05',
            'created_by' => $this->user->id,
        ]);

        // Slipping milestone (past target date, still pending)
        Milestone::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $project->id,
            'name' => 'Civil Handover',
            'status' => 'pending',
            'priority' => 'high',
            'target_date' => '2026-07-01',
        ]);

        // Completed milestone (must NOT count as slipping)
        Milestone::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $project->id,
            'name' => 'Mobilization',
            'status' => 'completed',
            'priority' => 'medium',
            'target_date' => '2026-06-05',
            'actual_date' => '2026-06-04',
        ]);

        $metrics = app(EvmService::class)->calculate($project, $asOf);

        // BAC from BOQ = 200,000; both leaf tasks planned 100% => PV = 200,000
        // Earned = (100% + 80%) / 2 = 90% => EV = 180,000; SPI = 0.90 => at_risk
        $this->assertSame(200000.0, $metrics['bac']);
        $this->assertSame(200000.0, $metrics['pv']);
        $this->assertSame(180000.0, $metrics['ev']);
        $this->assertSame(0.0, $metrics['ac']);
        $this->assertSame(0.9, $metrics['spi']);
        $this->assertNull($metrics['cpi']);
        $this->assertNull($metrics['eac']);
        $this->assertNull($metrics['etc']);
        $this->assertNull($metrics['vac']);
        $this->assertSame(2, $metrics['task_count']);
        $this->assertSame(1, $metrics['completed_tasks']);
        $this->assertSame(1, $metrics['overdue_tasks']);
        $this->assertSame(1, $metrics['slipping_milestones']);
        $this->assertSame('at_risk', $metrics['health']);
    }

    public function test_handles_zero_pv_and_ac_safely(): void
    {
        $project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Future Project',
            'code' => 'FUT-03',
            'status' => 'planning',
            'budget' => 50000,
        ]);

        $metrics = app(EvmService::class)->calculate($project, Carbon::parse('2026-05-01'));

        $this->assertSame(50000.0, $metrics['bac']);
        $this->assertSame(0.0, $metrics['pv']);
        $this->assertSame(0.0, $metrics['ev']);
        $this->assertSame(0.0, $metrics['ac']);
        $this->assertNull($metrics['spi']);
        $this->assertNull($metrics['cpi']);
        $this->assertNull($metrics['eac']);
        $this->assertNull($metrics['etc']);
        $this->assertNull($metrics['vac']);
        $this->assertSame('on_track', $metrics['health']);
    }

    public function test_ms_project_export_populates_resources_and_assignments_from_task_assignees(): void
    {
        $s = uniqid();
        $alice = User::create([
            'name' => 'Alice Engineer',
            'email' => "alice-{$s}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->company->id,
            'user_type' => 'member',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        $bob = User::create([
            'name' => 'Bob Foreman',
            'email' => "bob-{$s}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->company->id,
            'user_type' => 'member',
            'is_active' => true,
            'email_verified_at' => now(),
            'bypass_2fa' => true,
        ])->fresh();

        // Two tasks assigned to Alice, one to Bob, one unassigned
        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Design Review',
            'start_date' => '2026-06-01',
            'due_date' => '2026-06-05',
            'duration_days' => 5,
            'estimated_hours' => 40,
            'progress_percent' => 100,
            'assigned_to' => $alice->id,
            'sort_order' => 1,
            'created_by' => $this->user->id,
        ]);

        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Bridge Abutment',
            'start_date' => '2026-06-06',
            'due_date' => '2026-06-12',
            'duration_days' => 6,
            'estimated_hours' => 48,
            'progress_percent' => 50,
            'assigned_to' => $bob->id,
            'sort_order' => 2,
            'created_by' => $this->user->id,
        ]);

        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'As-Built Drawings',
            'start_date' => '2026-06-13',
            'due_date' => '2026-06-15',
            'duration_days' => 2,
            'estimated_hours' => 16,
            'progress_percent' => 0,
            'assigned_to' => $alice->id,
            'sort_order' => 3,
            'created_by' => $this->user->id,
        ]);

        Task::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Unassigned Milestone',
            'is_milestone' => true,
            'start_date' => '2026-06-16',
            'due_date' => '2026-06-16',
            'assigned_to' => null,
            'sort_order' => 4,
            'created_by' => $this->user->id,
        ]);

        $xmlString = app(MsProjectService::class)->export($this->project->id, $this->project->name);
        $xml = simplexml_load_string($xmlString);

        $this->assertNotFalse($xml);

        // 2 unique resources (Alice and Bob)
        $resources = $xml->Resources->Resource;
        $this->assertCount(2, $resources);

        $this->assertSame('1', (string) $resources[0]->UID);
        $this->assertSame('Alice Engineer', (string) $resources[0]->Name);
        $this->assertSame('AE', (string) $resources[0]->Initials);
        $this->assertSame($alice->email, (string) $resources[0]->EmailAddress);

        $this->assertSame('2', (string) $resources[1]->UID);
        $this->assertSame('Bob Foreman', (string) $resources[1]->Name);
        $this->assertSame('BF', (string) $resources[1]->Initials);
        $this->assertSame($bob->email, (string) $resources[1]->EmailAddress);

        // 3 assignments (2 for Alice on TaskUID 1 and 3, 1 for Bob on TaskUID 2; unassigned milestone skipped)
        $assignments = $xml->Assignments->Assignment;
        $this->assertCount(3, $assignments);

        $this->assertSame('1', (string) $assignments[0]->UID);
        $this->assertSame('1', (string) $assignments[0]->TaskUID);
        $this->assertSame('1', (string) $assignments[0]->ResourceUID);
        $this->assertSame('100', (string) $assignments[0]->PercentWorkComplete);
        $this->assertSame('PT40H0M0S', (string) $assignments[0]->Work);

        $this->assertSame('2', (string) $assignments[1]->UID);
        $this->assertSame('2', (string) $assignments[1]->TaskUID);
        $this->assertSame('2', (string) $assignments[1]->ResourceUID);
        $this->assertSame('50', (string) $assignments[1]->PercentWorkComplete);
        $this->assertSame('PT48H0M0S', (string) $assignments[1]->Work);

        $this->assertSame('3', (string) $assignments[2]->UID);
        $this->assertSame('3', (string) $assignments[2]->TaskUID);
        $this->assertSame('1', (string) $assignments[2]->ResourceUID);
        $this->assertSame('0', (string) $assignments[2]->PercentWorkComplete);
        $this->assertSame('PT16H0M0S', (string) $assignments[2]->Work);
    }
}
