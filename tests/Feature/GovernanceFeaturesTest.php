<?php

namespace Tests\Feature;

use App\Mail\WeeklyPartySummaryMail;
use App\Models\CdeProject;
use App\Models\Claim;
use App\Models\Company;
use App\Models\Contract;
use App\Models\DailySiteDiary;
use App\Models\ProjectObligation;
use App\Models\ProjectObligationItem;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\User;
use App\Services\HandOff\HandOffTracker;
use App\Services\Obligations\ObligationTracker;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GovernanceFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function makeProjectSetup(): array
    {
        $company = Company::create([
            'name' => 'Apex Builders',
            'slug' => 'apex-' . uniqid(),
            'is_active' => true,
        ]);

        $contractorUser = User::factory()->create(['company_id' => $company->id, 'user_type' => 'member']);
        $consultantUser = User::factory()->create(['company_id' => $company->id, 'user_type' => 'manager']);
        $auditorUser = User::factory()->create(['company_id' => $company->id, 'user_type' => 'company_admin']);

        $project = CdeProject::create([
            'company_id' => $company->id,
            'name' => 'Highway Upgrade',
            'code' => 'HW-' . rand(100, 999),
            'status' => 'active',
            'standards' => [
                'contract_form' => 'fidic_red_2017',
                'time_limits' => [
                    'rfi_response' => 7,
                    'claim_notice' => 28,
                    'determination' => 42,
                ],
            ],
        ]);

        $contractorParty = ProjectParty::create([
            'company_id' => $company->id,
            'cde_project_id' => $project->id,
            'name' => 'BuildCo',
            'role' => 'main_contractor',
            'lead_user_id' => $contractorUser->id,
            'contact_email' => $contractorUser->email,
        ]);

        $consultantParty = ProjectParty::create([
            'company_id' => $company->id,
            'cde_project_id' => $project->id,
            'name' => 'EngConsult',
            'role' => 'consultant',
            'lead_user_id' => $consultantUser->id,
            'contact_email' => $consultantUser->email,
        ]);

        $auditorParty = ProjectParty::create([
            'company_id' => $company->id,
            'cde_project_id' => $project->id,
            'name' => 'AuditFirm',
            'role' => 'auditor',
            'lead_user_id' => $auditorUser->id,
        ]);

        DB::table('cde_project_members')->insert([
            ['cde_project_id' => $project->id, 'user_id' => $contractorUser->id, 'role' => 'member', 'project_party_id' => $contractorParty->id],
            ['cde_project_id' => $project->id, 'user_id' => $consultantUser->id, 'role' => 'engineer', 'project_party_id' => $consultantParty->id],
            ['cde_project_id' => $project->id, 'user_id' => $auditorUser->id, 'role' => 'viewer', 'project_party_id' => $auditorParty->id],
        ]);

        return compact('company', 'project', 'contractorUser', 'consultantUser', 'auditorUser', 'contractorParty', 'consultantParty', 'auditorParty');
    }

    public function test_handoff_tracking_sets_turn_and_contract_deadlines_and_escalates(): void
    {
        $s = $this->makeProjectSetup();

        $rfi = Rfi::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'rfi_number' => 'RFI-001',
            'subject' => 'Rebar spacing',
            'question' => 'Confirm spacing?',
            'status' => 'open',
            'priority' => 'high',
            'raised_by' => $s['contractorUser']->id,
        ]);

        $this->assertSame($s['consultantParty']->id, $rfi->ball_in_court_party_id);
        $this->assertSame(now()->addDays(7)->toDateString(), $rfi->due_date->toDateString());

        $contract = Contract::create([
            'company_id' => $s['company']->id,
            'contract_number' => 'CTR-01',
            'title' => 'Main Works',
            'original_value' => 1000000,
            'revised_value' => 1000000,
            'status' => 'active',
        ]);

        $claim = Claim::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'contract_id' => $contract->id,
            'claim_number' => 'CLM-001',
            'title' => 'Delay from utility relocation',
            'status' => 'draft',
            'notice_date' => now()->subDays(27)->toDateString(),
            'submitted_by' => $s['contractorUser']->id,
        ]);

        // 28 days from notice_date (27 days ago) => 1 day left => triggers claim warning escalation!
        $this->assertSame($s['contractorParty']->id, $claim->ball_in_court_party_id);
        $this->assertSame(now()->addDays(1)->toDateString(), $claim->due_date->toDateString());

        $res = app(HandOffTracker::class)->escalateOverdue();
        $this->assertSame(1, $res['warned']);
    }

    public function test_approved_records_are_locked_and_require_revision_with_reason(): void
    {
        $s = $this->makeProjectSetup();

        $rfi = Rfi::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'rfi_number' => 'RFI-002',
            'subject' => 'Concrete grade',
            'question' => 'C30 or C35?',
            'status' => 'open',
            'priority' => 'medium',
            'raised_by' => $s['contractorUser']->id,
        ]);

        $this->assertFalse($rfi->isLocked());

        $rfi->update(['answer' => 'Use C35', 'status' => 'answered', 'answered_at' => now()]);
        $rfi->refresh();
        $this->assertTrue($rfi->isLocked());

        // Direct edit must be blocked
        $this->expectException(\DomainException::class);
        $rfi->update(['subject' => 'Tampered']);
    }

    public function test_formal_revision_creates_snapshot_and_unlocks_record(): void
    {
        $s = $this->makeProjectSetup();

        $rfi = Rfi::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'rfi_number' => 'RFI-003',
            'subject' => 'Drainage slope',
            'question' => 'Confirm 1:100?',
            'status' => 'answered',
            'answer' => 'Confirmed 1:100',
            'raised_by' => $s['contractorUser']->id,
        ]);

        $this->assertTrue($rfi->isLocked());

        $rev = $rfi->revise('Engineer issued updated drawing REV-B', $s['consultantUser']->id);
        $rfi->refresh();

        $this->assertFalse($rfi->isLocked());
        $this->assertSame(2, $rfi->revision_number);
        $this->assertSame('open', $rfi->status);
        $this->assertSame('Engineer issued updated drawing REV-B', $rev->reason);
        $this->assertSame('Confirmed 1:100', $rev->snapshot['answer']);
    }

    public function test_responsibility_matrix_enforces_roles_and_auditors_are_readonly(): void
    {
        $s = $this->makeProjectSetup();
        $matrix = app(ProjectResponsibilityMatrix::class);

        // Even though auditorUser is company_admin, being assigned as auditor on this project makes them strictly read-only
        $this->assertTrue($matrix->isAuditor($s['auditorUser'], $s['project']));
        $this->assertTrue($matrix->can($s['auditorUser'], $s['project'], 'view'));
        $this->assertFalse($matrix->can($s['auditorUser'], $s['project'], 'raise_rfi'));
        $this->assertFalse($matrix->can($s['auditorUser'], $s['project'], 'approve_variation'));

        // Contractor can raise RFI & submit claims, cannot answer RFI or determine claims
        $this->assertTrue($matrix->can($s['contractorUser'], $s['project'], 'raise_rfi'));
        $this->assertTrue($matrix->can($s['contractorUser'], $s['project'], 'submit_claim'));
        $this->assertFalse($matrix->can($s['contractorUser'], $s['project'], 'answer_rfi'));
        $this->assertFalse($matrix->can($s['contractorUser'], $s['project'], 'determine_claim'));

        // Consultant can answer RFI & determine claims
        $this->assertTrue($matrix->can($s['consultantUser'], $s['project'], 'answer_rfi'));
        $this->assertTrue($matrix->can($s['consultantUser'], $s['project'], 'determine_claim'));
    }

    public function test_obligations_require_record_from_responsible_party_and_weekly_summary_emails_lead(): void
    {
        Mail::fake();
        $s = $this->makeProjectSetup();

        $obligation = ProjectObligation::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'project_party_id' => $s['contractorParty']->id,
            'record_type' => 'daily_diary',
            'frequency' => 'daily',
            'weekdays' => [1, 2, 3, 4, 5],
            'grace_days' => 0,
            'starts_on' => now()->startOfWeek()->toDateString(),
            'is_active' => true,
        ]);

        $mon = now()->startOfWeek()->toDateString();
        $tue = now()->startOfWeek()->addDay()->toDateString();

        // Record entered by Consultant (wrong party) on Monday must NOT satisfy Contractor's obligation
        DailySiteDiary::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'diary_date' => $mon,
            'prepared_by' => $s['consultantUser']->id,
        ]);

        // Record entered by Contractor (responsible party) on Tuesday DOES satisfy Tuesday's obligation
        DailySiteDiary::create([
            'company_id' => $s['company']->id,
            'cde_project_id' => $s['project']->id,
            'diary_date' => $tue,
            'prepared_by' => $s['contractorUser']->id,
        ]);

        app(ObligationTracker::class)->sync($s['project'], \Carbon\CarbonImmutable::parse($tue));

        $monItem = ProjectObligationItem::where('project_obligation_id', $obligation->id)
            ->whereDate('period_start', $mon)
            ->first();
        $tueItem = ProjectObligationItem::where('project_obligation_id', $obligation->id)
            ->whereDate('period_start', $tue)
            ->first();

        $this->assertNotNull($monItem);
        $this->assertNotSame('met', $monItem->status);
        $this->assertNotNull($tueItem);
        $this->assertSame('met', $tueItem->status);

        // Weekly summary email sent to party lead
        $this->artisan('obligations:weekly-summary', ['--project' => $s['project']->id])
            ->assertExitCode(0);

        Mail::assertQueued(WeeklyPartySummaryMail::class, function ($mail) use ($s) {
            return $mail->hasTo($s['contractorUser']->email);
        });
    }
}
