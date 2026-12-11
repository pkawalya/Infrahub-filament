<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\DataHealthPage;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectGroup;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\Submittal;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Models\WorkflowTemplate;
use App\Services\CompanyBackup\TenantDataMap;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectStandards;
use App\Services\WorkflowExecutionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Project groups: teams across parties that get permissions, routed work and approval steps. */
class ProjectGroupsTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $company;

    protected User $admin;

    protected CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create(['name' => "Grp {$s}", 'slug' => "grp-{$s}", 'is_active' => true]);
        $this->admin = User::create(['name' => 'Admin', 'email' => "grp_a_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Dam', 'code' => "GD{$s}", 'status' => 'active']);

        Filament::setCurrentPanel('app');
        $this->actingAs($this->admin);
    }

    protected function person(string $partyRole): User
    {
        $u = User::create(['name' => ucfirst($partyRole).' '.uniqid(), 'email' => $partyRole.'_'.uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $party = ProjectParty::withoutGlobalScopes()->firstOrCreate(
            ['cde_project_id' => $this->project->id, 'role' => $partyRole],
            ['company_id' => $this->company->id, 'name' => ucfirst($partyRole).' Co']
        );
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $u->id, 'role' => 'member', 'project_party_id' => $party->id]);

        return $u;
    }

    protected function group(string $name, array $members, ?User $lead = null, array $caps = []): ProjectGroup
    {
        $group = ProjectGroup::create(['cde_project_id' => $this->project->id, 'name' => $name, 'lead_user_id' => $lead?->id, 'capabilities' => $caps]);
        $group->members()->sync(collect($members)->pluck('id'));

        return $group;
    }

    public function test_admins_create_and_edit_groups_on_data_health(): void
    {
        $engineer = $this->person('consultant');
        $client = $this->person('client');

        Livewire::test(DataHealthPage::class, ['record' => $this->project->getRouteKey()])
            ->callAction('addGroup', data: [
                'name' => 'Design review panel', 'description' => 'Reviews shop drawings',
                'member_ids' => [$engineer->id, $client->id], 'lead_user_id' => $engineer->id,
                'capabilities' => ['review_submittal'],
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Design review panel');

        $group = ProjectGroup::where('cde_project_id', $this->project->id)->firstOrFail();
        $this->assertSame($this->company->id, (int) $group->company_id);
        $this->assertEqualsCanonicalizing([$engineer->id, $client->id], $group->members()->pluck('users.id')->all());

        // Names are unique per project.
        Livewire::test(DataHealthPage::class, ['record' => $this->project->getRouteKey()])
            ->callAction('addGroup', data: ['name' => 'Design review panel'])
            ->assertHasActionErrors(['name']);

        Livewire::test(DataHealthPage::class, ['record' => $this->project->getRouteKey()])
            ->callAction('editGroup', arguments: ['group' => $group->id], data: ['name' => 'Design panel', 'capabilities' => ['verify_ncr']])
            ->assertHasNoActionErrors();
        $this->assertSame('Design panel', $group->fresh()->name);
        $this->assertSame(['verify_ncr'], $group->fresh()->capabilities);
        $this->assertCount(2, $group->members, 'members kept');
    }

    public function test_groups_add_permissions_but_auditors_stay_read_only(): void
    {
        $sub = $this->person('subcontractor');
        $auditor = $this->person('auditor');
        $matrix = app(ProjectResponsibilityMatrix::class);

        $this->assertFalse($matrix->can($sub, $this->project, 'review_submittal'));

        $this->group('QA team', [$sub, $auditor], caps: ['review_submittal']);

        $this->assertTrue($matrix->can($sub, $this->project, 'review_submittal'));
        $this->assertFalse($matrix->can($sub, $this->project, 'approve_variation'), 'only what the group grants');
        $this->assertFalse($matrix->can($auditor, $this->project, 'review_submittal'));
    }

    public function test_work_can_be_routed_to_a_group_and_every_member_sees_it(): void
    {
        $lead = $this->person('consultant');
        $member = $this->person('client');
        $contractor = $this->person('main_contractor');
        $group = $this->group('Design review panel', [$lead, $member], $lead);

        $this->project->update(['standards' => ProjectStandards::normalizeProject([
            'own_routes' => true, 'routes' => ['submittal' => ['review' => "group:{$group->id}"]],
        ])]);
        $this->assertSame('Group: Design review panel', ProjectStandards::projectRouteChoices($this->project->fresh())["group:{$group->id}"]);

        $sub = Submittal::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'submittal_number' => 'SUB-1', 'title' => 'Rebar', 'status' => 'pending', 'submitted_by' => $contractor->id]);

        $this->assertSame($group->id, (int) $sub->ball_in_court_group_id);
        $this->assertSame($lead->id, (int) $sub->ball_in_court_user_id, 'the group lead acts');
        $this->assertStringStartsWith('Design review panel', $sub->fresh()->handOffBadgeLabel());

        $mine = app(HandOffTracker::class)->openHandOffsForProject($this->project, $member);
        $this->assertSame(['SUB-1'], $mine->pluck('reference')->all(), 'any member sees it in My actions');
        $this->assertTrue((bool) $mine->first()['group_id']);
        $this->assertCount(0, app(HandOffTracker::class)->openHandOffsForProject($this->project, $contractor));

        // Returned to the contractor: no longer the group's.
        $sub->update(['status' => 'revise_resubmit']);
        $this->assertNull($sub->fresh()->ball_in_court_group_id);
    }

    public function test_approval_chain_steps_can_be_approved_by_a_group_on_the_records_project(): void
    {
        $qa = $this->person('consultant');
        $outsider = $this->person('client');
        $this->group('QA team', [$qa]);

        $template = WorkflowTemplate::create(['company_id' => $this->company->id, 'module_type' => 'rfi', 'name' => 'QA sign-off', 'is_active' => true]);
        WorkflowStep::create(['workflow_template_id' => $template->id, 'step_sequence' => 1, 'name' => 'QA review', 'approver_group' => 'QA team']);
        $rfi = Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-1', 'subject' => 'Spec', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $this->admin->id]);
        $instance = WorkflowInstance::create(['company_id' => $this->company->id, 'workflow_template_id' => $template->id, 'approvable_type' => Rfi::class, 'approvable_id' => $rfi->id, 'current_step_sequence' => 1, 'status' => 'pending']);

        $service = app(WorkflowExecutionService::class);
        $this->assertTrue($service->canUserApprove($instance, $qa));
        $this->assertFalse($service->canUserApprove($instance, $outsider));
        $this->assertSame('Group: QA team', $service->getStepTimeline($instance)[0]['approver']);
    }

    public function test_groups_are_part_of_company_backups(): void
    {
        $map = app(TenantDataMap::class);

        $this->assertTrue($map->owns('project_groups'));
        $this->assertTrue($map->owns('project_group_user'));
    }

    public function test_approval_steps_save_with_only_a_role_or_a_person(): void
    {
        $template = WorkflowTemplate::create(['company_id' => $this->company->id, 'module_type' => 'ncr', 'name' => 'NCR close-out', 'is_active' => true]);

        $byRole = WorkflowStep::create(['workflow_template_id' => $template->id, 'step_sequence' => 1, 'name' => 'Engineer', 'approver_role' => 'engineer']);
        $byUser = WorkflowStep::create(['workflow_template_id' => $template->id, 'step_sequence' => 2, 'name' => 'PM', 'assigned_user_id' => $this->admin->id]);

        $this->assertSame(['role', 'engineer'], [$byRole->approver_type, $byRole->approver_id]);
        $this->assertSame(['user', (string) $this->admin->id], [$byUser->approver_type, $byUser->approver_id]);
    }

    public function test_people_removed_from_the_project_lose_everything_their_groups_gave_them(): void
    {
        $lead = $this->person('consultant');
        $member = $this->person('subcontractor');
        $group = $this->group('QA team', [$lead, $member], $lead, ['review_submittal']);
        $matrix = app(ProjectResponsibilityMatrix::class);
        $this->assertTrue($matrix->can($member, $this->project, 'review_submittal'));

        // Removed behind the app's back (stale rows): membership is checked on use.
        DB::table('cde_project_members')->where('cde_project_id', $this->project->id)->whereIn('user_id', [$lead->id, $member->id])->delete();

        $this->assertFalse($matrix->can($member, $this->project, 'review_submittal'), 'no permissions off the project');
        $this->assertSame([], ProjectGroup::idsFor($this->project->id, $member->id));
        $this->assertNull($group->fresh()->actingUserId(), 'a removed lead is not given work');

        $template = WorkflowTemplate::create(['company_id' => $this->company->id, 'module_type' => 'rfi', 'name' => 'QA', 'is_active' => true]);
        WorkflowStep::create(['workflow_template_id' => $template->id, 'step_sequence' => 1, 'name' => 'QA review', 'approver_group' => 'QA team']);
        $rfi = Rfi::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'rfi_number' => 'RFI-9', 'subject' => 'x', 'question' => '?', 'priority' => 'low', 'status' => 'open', 'raised_by' => $this->admin->id]);
        $instance = WorkflowInstance::create(['company_id' => $this->company->id, 'workflow_template_id' => $template->id, 'approvable_type' => Rfi::class, 'approvable_id' => $rfi->id, 'current_step_sequence' => 1, 'status' => 'pending']);
        $this->assertFalse(app(WorkflowExecutionService::class)->canUserApprove($instance, $member));
    }

    public function test_removing_someone_from_the_company_clears_their_groups(): void
    {
        $lead = $this->person('consultant');
        $other = $this->person('client');
        $group = $this->group('QA team', [$lead, $other], $lead);
        app(\App\Services\CompanyMembership::class)->grant($lead, $this->company->id, 'member');

        app(\App\Services\CompanyMembership::class)->revoke($lead, $this->company->id);

        $group->refresh();
        $this->assertNull($group->lead_user_id);
        $this->assertSame([$other->id], $group->members()->pluck('users.id')->all());
        $this->assertSame($other->id, $group->actingUserId(), 'work goes to the next member');
    }
}
