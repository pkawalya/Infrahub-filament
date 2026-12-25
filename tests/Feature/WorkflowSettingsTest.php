<?php

namespace Tests\Feature;

use App\Filament\App\Pages\WorkflowSettingsPage;
use App\Filament\App\Resources\CdeProjectResource\Pages\EditCdeProject;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectParty;
use App\Models\Submittal;
use App\Models\User;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectStandards;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Company admins configure who acts next and what each party may do; projects can override. */
class WorkflowSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected Company $company;

    protected User $admin;

    protected User $contractor;

    protected User $client;

    protected CdeProject $project;

    protected ProjectParty $clientParty;

    protected ProjectParty $consultantParty;

    protected function setUp(): void
    {
        parent::setUp();

        $s = uniqid();
        $this->company = Company::create(['name' => "Wf {$s}", 'slug' => "wf-{$s}", 'is_active' => true]);
        $mk = fn ($type, $tag) => User::create(['name' => $tag, 'email' => "wf_{$tag}_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => $type, 'is_active' => true]);
        $this->admin = $mk('company_admin', 'admin');
        $this->contractor = $mk('member', 'contractor');
        $this->client = $mk('member', 'client');
        $consultant = $mk('member', 'consultant');

        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Bridge', 'code' => "BR{$s}", 'status' => 'active']);

        $party = fn ($role, User $lead) => ProjectParty::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => ucfirst($role), 'role' => $role, 'lead_user_id' => $lead->id]);
        $contractorParty = $party('main_contractor', $this->contractor);
        $this->clientParty = $party('client', $this->client);
        $this->consultantParty = $party('consultant', $consultant);

        DB::table('cde_project_members')->insert([
            ['cde_project_id' => $this->project->id, 'user_id' => $this->contractor->id, 'role' => 'member', 'project_party_id' => $contractorParty->id],
            ['cde_project_id' => $this->project->id, 'user_id' => $this->client->id, 'role' => 'member', 'project_party_id' => $this->clientParty->id],
            ['cde_project_id' => $this->project->id, 'user_id' => $consultant->id, 'role' => 'member', 'project_party_id' => $this->consultantParty->id],
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel('app');
    }

    protected function submittal(): Submittal
    {
        return Submittal::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'submittal_number' => 'SUB-'.uniqid(), 'title' => 'Rebar shop drawings', 'status' => 'pending', 'submitted_by' => $this->contractor->id]);
    }

    public function test_default_routing_matches_the_original_rules(): void
    {
        $this->assertSame($this->consultantParty->id, $this->submittal()->ball_in_court_party_id);
    }

    public function test_company_routing_changes_who_holds_the_ball(): void
    {
        Livewire::test(WorkflowSettingsPage::class)
            ->assertOk()
            ->assertSet('data.routes.submittal.review', 'consultant')
            ->set('data.routes.submittal.review', 'client')
            ->call('save')
            ->assertHasNoFormErrors();

        $sub = $this->submittal();
        $this->assertSame($this->clientParty->id, $sub->ball_in_court_party_id);
        $this->assertSame($this->client->id, $sub->ball_in_court_user_id);

        // Returned → back to the originator (the contractor who submitted).
        $sub->update(['status' => 'revise_resubmit']);
        $this->assertSame($this->contractor->id, $sub->fresh()->ball_in_court_user_id);
    }

    public function test_a_project_can_set_its_own_routing(): void
    {
        app(ProjectStandards::class)->saveCompany($this->company, ['routes' => ['submittal' => ['review' => 'client']]]);

        $this->project->update(['standards' => ProjectStandards::normalizeProject([
            'own_routes' => true, 'routes' => ['submittal' => ['review' => 'consultant', 'returned' => 'bogus']],
        ])]);

        $std = app(ProjectStandards::class)->forProject($this->project->fresh());
        $this->assertSame('consultant', $std['routes']['submittal']['review']);
        $this->assertSame('originator', $std['routes']['submittal']['returned'], 'invalid choices are dropped');
        $this->assertSame($this->consultantParty->id, $this->submittal()->ball_in_court_party_id);
    }

    public function test_company_matrix_is_the_default_for_projects_and_auditors_stay_read_only(): void
    {
        $matrix = app(ProjectResponsibilityMatrix::class);
        $this->assertFalse($matrix->can($this->contractor, $this->project, 'answer_rfi'));

        Livewire::test(WorkflowSettingsPage::class)
            ->set('data.matrix.do.main_contractor', ['view', 'raise_rfi', 'answer_rfi'])
            ->set('data.matrix.do.auditor', ['view', 'approve_variation'])
            ->set('data.matrix.see.auditor', ['see_costs'])
            ->call('save');

        $project = $this->project->fresh();
        $this->assertTrue($matrix->can($this->contractor, $project, 'answer_rfi'));
        $this->assertFalse($matrix->can($this->contractor, $project, 'submit_claim'), 'unticked capabilities are removed');
        $this->assertFalse($matrix->matrixForProject($project)['auditor']['approve_variation']);
        $this->assertFalse($matrix->matrixForProject($project)['auditor']['see_costs'], 'finances are opened per project, never for every auditor');

        // A project's own matrix still wins over the company default.
        $project->update(['standards' => ['matrix' => ['main_contractor' => ['answer_rfi' => false]]]]);
        $this->assertFalse($matrix->can($this->contractor, $project->fresh(), 'answer_rfi'));
    }

    public function test_saving_one_settings_page_keeps_the_other(): void
    {
        app(ProjectStandards::class)->saveCompany($this->company, ['routes' => ['rfi' => ['respond' => 'client']]]);
        app(ProjectStandards::class)->saveCompany($this->company->fresh(), ['notify_missed' => true]);

        $this->assertSame('client', app(ProjectStandards::class)->company($this->company->fresh())['routes']['rfi']['respond']);
    }

    public function test_project_settings_save_keeps_the_project_matrix(): void
    {
        $this->project->update(['standards' => ['matrix' => ['client' => ['raise_rfi' => false]]]]);

        Livewire::test(EditCdeProject::class, ['record' => $this->project->getRouteKey()])
            ->set('data.standards.own_routes', true)
            ->assertSet('data.standards.routes.rfi.respond', 'consultant')
            ->set('data.standards.routes.rfi.respond', 'supervisor')
            ->call('save')
            ->assertHasNoFormErrors();

        $standards = $this->project->fresh()->standards;
        $this->assertFalse($standards['matrix']['client']['raise_rfi']);
        $this->assertSame('supervisor', $standards['routes']['rfi']['respond']);
    }

    public function test_only_company_admins_can_open_workflow_settings(): void
    {
        $this->actingAs($this->contractor);
        $this->assertFalse(WorkflowSettingsPage::canAccess());
    }
}
