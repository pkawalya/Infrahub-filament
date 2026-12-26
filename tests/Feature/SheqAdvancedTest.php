<?php

namespace Tests\Feature;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CrewAttendance;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SheqRiskAssessment;
use App\Models\ToolboxTalk;
use App\Models\User;
use App\Services\Sheq\SheqMetrics;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SheqAdvancedTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $s = uniqid();
        $this->company = Company::create(['name' => "Adv SHEQ {$s}", 'slug' => "adv-sheq-{$s}", 'is_active' => true]);
        $this->admin = User::create([
            'name' => 'SHEQ Admin', 'email' => "sheq-{$s}@test.com", 'password' => bcrypt('x'),
            'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'name' => 'Power Substation', 'code' => 'SUB', 'status' => 'active',
        ]);
        $this->company->enableModule('sheq');
        $this->project->enableModule('sheq');
        $this->actingAs($this->admin);
    }

    public function test_risk_assessment_auto_calculates_inherent_and_residual_scores(): void
    {
        if (! Schema::hasTable('sheq_risk_assessments')) {
            $this->markTestSkipped('sheq_risk_assessments table not yet migrated in test DB');
        }

        $risk = SheqRiskAssessment::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'risk_number' => 'RSK-'.uniqid(),
            'title' => 'Excavation collapse',
            'category' => 'safety',
            'hazard' => 'Unshored trench deeper than 1.5m',
            'likelihood' => 4,
            'severity' => 5,
            'controls' => 'Trench shoring and daily inspection',
            'residual_likelihood' => 2,
            'residual_severity' => 3,
            'created_by' => $this->admin->id,
        ]);

        $this->assertSame(20, $risk->risk_score);
        $this->assertSame('critical', $risk->risk_level);
        $this->assertSame(6, $risk->residual_score);
        $this->assertSame('medium', $risk->residual_level);
    }

    public function test_toolbox_talk_counts_attendees_automatically(): void
    {
        $talk = ToolboxTalk::create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'title' => 'Morning LOTO briefing',
            'topic' => 'electrical',
            'conducted_date' => now(),
            'conducted_by' => $this->admin->id,
            'attendees' => ['Jane', 'Sam', 'Ali'],
        ]);

        $this->assertSame(3, $talk->attendee_count);
    }

    public function test_iso_metrics_compute_trir_ltifr_ptw_and_overdue_capas(): void
    {
        CrewAttendance::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'cde_project_id' => $this->project->id,
            'user_id' => $this->admin->id,
            'attendance_date' => today(),
            'hours_worked' => 10,
            'overtime_hours' => 0,
            'status' => 'present',
        ]);

        // 1 LTI (also counts as recordable) + 2 near misses
        SafetyIncident::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
            'incident_number' => 'INC-'.uniqid(), 'title' => 'Fall from scaffold',
            'type' => 'lost_time', 'severity' => 'major', 'status' => 'investigating',
            'incident_date' => now(), 'reported_by' => $this->admin->id,
        ]);
        foreach ([1, 2] as $i) {
            SafetyIncident::withoutGlobalScopes()->create([
                'company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
                'incident_number' => 'NM-'.$i.'-'.uniqid(), 'title' => 'Dropped tool',
                'type' => 'near_miss', 'severity' => 'minor', 'status' => 'reported',
                'incident_date' => now(), 'reported_by' => $this->admin->id,
            ]);
        }

        // 1 expired active PTW
        SafetyIncident::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
            'incident_number' => 'PTW-'.uniqid(), 'ptw_number' => 'PTW-'.uniqid(),
            'title' => 'Hot work bay 2', 'type' => 'other', 'severity' => 'low', 'status' => 'reported',
            'incident_date' => now(), 'reported_by' => $this->admin->id,
            'is_ptw' => true, 'ptw_type' => 'hot_work', 'ptw_status' => 'active',
            'ptw_valid_from' => now()->subDay(), 'ptw_valid_until' => now()->subHour(),
        ]);

        // 1 overdue NCR
        Ncr::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
            'ncr_number' => 'NCR-'.uniqid(), 'title' => 'Rebar spacing',
            'type' => 'product', 'severity' => 'major', 'status' => 'open',
            'due_date' => today()->subDays(2), 'reported_by' => $this->admin->id,
        ]);

        $m = app(SheqMetrics::class)->forProject($this->project);

        $this->assertSame(10.0, $m['man_hours']);
        $this->assertSame(1, $m['recordable']);
        $this->assertSame(1, $m['lti']);
        $this->assertSame(20000.0, $m['trir']);      // 1 * 200,000 / 10
        $this->assertSame(100000.0, $m['ltifr']);    // 1 * 1,000,000 / 10
        $this->assertSame(2.0, $m['near_miss_ratio']);
        $this->assertSame(1, $m['ptw_active']);
        $this->assertSame(1, $m['ptw_expired']);
        $this->assertSame(1, $m['overdue_capas']);
    }

    public function test_safety_pack_report_renders_for_authorized_user(): void
    {
        $response = $this->get(route('projects.sheq-report', $this->project));

        $response->assertOk()
            ->assertSee($this->project->name)
            ->assertSee('SHEQ Safety')
            ->assertSee('TRIR')
            ->assertSee('LTIFR');
    }
}
