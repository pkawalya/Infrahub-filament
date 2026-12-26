<?php

namespace Tests\Feature;

use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Ncr;
use App\Models\ProjectParty;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SnagItem;
use App\Models\SocialRecord;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectVisibility;
use App\Services\Sheq\SheqSignOff;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sign-off steps for SHEQ records (incidents, NCRs, inspections, snags, social records). */
class SheqWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    /** @var array<string, User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        $s = uniqid();
        $this->company = Company::create(['name' => "SHEQ {$s}", 'slug' => "sheq-{$s}", 'is_active' => true]);
        $this->people['admin'] = $this->user('company_admin');
        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'name' => 'Road Upgrade', 'code' => 'RD', 'status' => 'active',
        ]);
        foreach (['sheq', 'cde', 'core'] as $module) {
            $this->company->enableModule($module);
            $this->project->enableModule($module);
        }
        foreach (['main_contractor' => 'manager', 'consultant' => 'external', 'client' => 'external', 'subcontractor' => 'external'] as $role => $type) {
            $party = ProjectParty::withoutGlobalScopes()->create([
                'cde_project_id' => $this->project->id, 'company_id' => $this->company->id, 'role' => $role, 'name' => ucfirst($role),
            ]);
            $this->people[$role] = $this->user($type);
            DB::table('cde_project_members')->insert([
                'cde_project_id' => $this->project->id, 'user_id' => $this->people[$role]->id, 'role' => 'member', 'project_party_id' => $party->id,
            ]);
        }
        ProjectVisibility::forget();
        $this->as('admin');
    }

    private function user(string $type): User
    {
        return User::create([
            'name' => $type, 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id,
            'user_type' => $type, 'is_active' => true, 'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
    }

    private function as(string $who): User
    {
        $this->actingAs($this->people[$who]);

        return $this->people[$who];
    }

    private function signOff(): SheqSignOff
    {
        return app(SheqSignOff::class);
    }

    private function workflow(array $settings = [], array $steps = ['consultant', 'client'], string $name = 'SHEQ sign-off'): WorkflowTemplate
    {
        $workflow = WorkflowTemplate::create([
            'company_id' => $this->company->id, 'module_type' => SheqSignOff::MODULE, 'name' => $name, 'is_active' => true, 'settings' => $settings,
        ]);
        foreach ($steps as $i => $party) {
            $workflow->steps()->create([
                'step_sequence' => $i + 1, 'name' => "Step {$party}", 'approver_type' => 'party', 'approver_party' => $party, 'days' => 5,
            ]);
        }

        return $workflow;
    }

    private function incident(array $data = []): SafetyIncident
    {
        return SafetyIncident::withoutGlobalScopes()->create($data + [
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'incident_number' => 'INC-'.uniqid(),
            'title' => 'Slip near trench', 'type' => 'near_miss', 'severity' => 'minor', 'status' => 'investigating',
            'incident_date' => now(), 'reported_by' => $this->people['main_contractor']->id, 'investigated_by' => $this->people['main_contractor']->id,
        ]);
    }

    private function ncr(array $data = []): Ncr
    {
        return Ncr::withoutGlobalScopes()->create($data + [
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'ncr_number' => 'NCR-'.uniqid(),
            'title' => 'Concrete honeycombing', 'type' => 'product', 'severity' => 'major', 'status' => 'investigating',
            'reported_by' => $this->people['consultant']->id, 'assigned_to' => $this->people['main_contractor']->id,
            'root_cause' => 'Poor vibration',
        ]);
    }

    private function refused(\Closure $do): void
    {
        try {
            $do();
        } catch (\DomainException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('expected DomainException to be thrown');
    }

    public function test_incident_sign_off_starts_when_resolved_and_closes_on_last_step(): void
    {
        $this->workflow(['registers' => ['incidents']]);
        $incident = $this->incident();

        // Not started while investigating
        $this->assertFalse($this->signOff()->inReview($incident));

        // Main contractor marks it resolved -> sign-off starts automatically
        $this->as('main_contractor');
        $incident->update(['status' => 'resolved', 'root_cause' => 'Wet surface', 'corrective_action' => 'Added matting']);

        $this->assertTrue($this->signOff()->inReview($incident));
        $this->assertSame('Step consultant', $incident->openReview()->first()->currentStep()->name);

        // Editing is blocked while waiting for sign-off
        $this->refused(fn () => $incident->update(['title' => 'Changed title']));

        // Direct close is blocked
        $this->refused(fn () => $incident->update(['status' => 'closed']));

        // Client cannot act on consultant's step
        $this->refused(fn () => $this->signOff()->approve($incident, $this->as('client')));

        // Consultant approves step 1 -> moves to client
        $next = $this->signOff()->approve($incident, $this->as('consultant'), 'Looks good');
        $this->assertSame('Step client', $next);
        $this->assertSame('resolved', $incident->fresh()->status);

        // Client approves final step -> incident closes
        $next = $this->signOff()->approve($incident, $this->as('client'), 'Closed out');
        $this->assertNull($next);
        $this->assertSame('closed', $incident->fresh()->status);
        $this->assertTrue($this->signOff()->isSignedOff($incident->fresh()));

        // Title edit blocked after sign-off, but preventive_action (lessons learned) is allowed
        $this->refused(fn () => $incident->fresh()->update(['title' => 'Nope']));
        $incident->fresh()->update(['preventive_action' => 'Daily slip check']);
        $this->assertSame('Daily slip check', $incident->fresh()->preventive_action);
    }

    public function test_ncr_sign_off_blocks_direct_verify_and_close_and_completes_on_last_step(): void
    {
        $this->workflow(['registers' => ['ncrs']], ['consultant']);
        $ncr = $this->ncr();

        // Direct verify or close is refused when workflow applies
        $this->refused(fn () => $ncr->update(['status' => 'verified']));
        $this->refused(fn () => $ncr->update(['status' => 'closed']));

        // Reporting corrective action starts sign-off
        $this->as('main_contractor');
        $ncr->update(['status' => 'corrective_action', 'corrective_action' => 'Re-poured column']);
        $this->assertTrue($this->signOff()->inReview($ncr));

        // Consultant signs off -> NCR becomes closed with verification/closure notes populated
        $this->signOff()->approve($ncr, $this->as('consultant'), 'Verified on site');
        $fresh = $ncr->fresh();
        $this->assertSame('closed', $fresh->status);
        $this->assertNotNull($fresh->verified_at);
        $this->assertNotNull($fresh->closed_at);
        $this->assertNotEmpty($fresh->verification_notes);

        // Closed NCR cannot be reopened through SheqSignOff (formal revision is used instead)
        $this->assertFalse($this->signOff()->canReopen($fresh, $this->as('admin')));
    }

    public function test_self_approval_is_refused_unless_enabled(): void
    {
        $this->workflow(['registers' => ['inspections']], ['consultant']);
        $this->as('consultant');
        $inspection = SafetyInspection::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'inspection_number' => 'INSP-'.uniqid(),
            'title' => 'Scaffold check', 'status' => 'in_progress', 'scheduled_date' => now(), 'inspector_id' => $this->people['consultant']->id,
        ]);
        $inspection->update(['status' => 'completed', 'score' => 92]);

        $this->assertTrue($this->signOff()->inReview($inspection));
        $this->assertFalse($this->signOff()->canAct($inspection, $this->people['consultant']));
        $this->refused(fn () => $this->signOff()->approve($inspection, $this->people['consultant']));
    }

    public function test_send_back_withdraw_and_reopen_for_snags_and_social_records(): void
    {
        $this->workflow(['registers' => ['snags', 'social']], ['consultant']);

        // Snag: send back returns it to in_progress
        $this->as('main_contractor');
        $snag = SnagItem::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'snag_number' => 'SNG-'.uniqid(),
            'title' => 'Paint scuff', 'severity' => 'minor', 'status' => 'in_progress', 'assigned_to' => $this->people['main_contractor']->id,
        ]);
        $snag->update(['status' => 'resolved']);
        $this->signOff()->sendBack($snag, $this->as('consultant'), 'Still visible in hallway');
        $this->assertSame('in_progress', $snag->fresh()->status);

        // Social record: withdraw by submitter returns it to in_progress
        $this->as('main_contractor');
        $social = SocialRecord::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'record_number' => 'SOC-'.uniqid(),
            'title' => 'Road dust complaint', 'category' => 'grievance', 'priority' => 'normal', 'status' => 'in_progress',
            'record_date' => now(), 'assigned_to' => $this->people['main_contractor']->id,
        ]);
        $social->update(['status' => 'resolved']);
        $this->signOff()->withdraw($social, $this->as('main_contractor'));
        $this->assertSame('in_progress', $social->fresh()->status);

        // Re-submit, sign off, then admin reopens
        $social->fresh()->update(['status' => 'resolved']);
        $this->signOff()->approve($social->fresh(), $this->as('consultant'));
        $this->assertSame('closed', $social->fresh()->status);
        $this->signOff()->reopen($social->fresh(), $this->as('admin'), 'Follow-up complaint received');
        $this->assertSame('in_progress', $social->fresh()->status);
    }

    public function test_serious_and_minor_conditions_pick_the_matching_workflow(): void
    {
        $serious = $this->workflow(['registers' => ['incidents'], 'level' => 'serious'], ['consultant', 'client'], 'Serious incidents');
        $minor = $this->workflow(['registers' => ['incidents'], 'level' => 'minor'], ['consultant'], 'Minor incidents');

        $minorIncident = $this->incident(['severity' => 'minor']);
        $majorIncident = $this->incident(['severity' => 'critical']);
        $unknownIncident = $this->incident(['severity' => 'unclassified']);

        $this->assertSame($minor->id, $this->signOff()->workflowFor($minorIncident)?->id);
        $this->assertSame($serious->id, $this->signOff()->workflowFor($majorIncident)?->id);
        $this->assertSame($serious->id, $this->signOff()->workflowFor($unknownIncident)?->id);
    }

    public function test_hand_off_tracker_and_project_navigation_surface_pending_sign_offs(): void
    {
        $this->workflow(['registers' => ['incidents']], ['client']);
        $this->as('main_contractor');
        $incident = $this->incident();
        $incident->update(['status' => 'resolved']);

        // Client does not normally have see_site, yet can open SHEQ because a step asks for them.
        $this->assertTrue(ProjectNavigation::canOpen($this->project, $this->people['client'], 'sheq'));

        // HandOffTracker lists the sign-off for the client.
        $items = app(HandOffTracker::class)->openHandOffsForProject($this->project, $this->people['client']);
        $this->assertTrue($items->contains(fn ($item) => $item['type'] === 'sheq_sign_off' && $item['reference'] === $incident->incident_number));
    }
}
