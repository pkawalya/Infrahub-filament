<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource;
use App\Filament\App\Resources\CdeProjectResource\Pages\DataHealthPage;
use App\Filament\App\Resources\CdeProjectResource\Pages\Modules;
use App\Filament\App\Resources\CdeProjectResource\Pages\ViewCdeProject;
use App\Filament\App\Resources\DrawingResource\Pages as DrawingPages;
use App\Filament\App\Resources\TaskResource;
use App\Filament\App\Resources\TaskResource\Pages as TaskPages;
use App\Filament\App\Resources\WorkOrderResource;
use App\Filament\App\Resources\WorkOrderResource\Pages as WorkOrderPages;
use App\Filament\App\Support\JumpToSearchProvider;
use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Models\ChangeOrder;
use App\Models\Client;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Ncr;
use App\Models\ProjectParty;
use App\Models\Rfi;
use App\Models\Subcontractor;
use App\Models\SubcontractorPackage;
use App\Models\Submittal;
use App\Models\Task;
use App\Models\Transmittal;
use App\Models\TransmittalItem;
use App\Models\User;
use App\Services\CompanyMembership;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\TeamInvitations;
use App\Support\CurrencyHelper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Clients, consultants, subcontractors and authorities on a project: what each
 * may open, which records they see, and who approves documents.
 */
class ExternalPeopleTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $admin;

    private CdeProject $project;

    private CdeProject $otherProject;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('app');
        $s = uniqid();
        $this->company = Company::create(['name' => "Ext {$s}", 'slug' => "ext-{$s}", 'is_active' => true]);
        foreach (['project' => 'Bridge', 'otherProject' => 'Secret tower'] as $property => $name) {
            $this->{$property} = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => $name, 'code' => $s.$property, 'status' => 'active', 'budget' => 987654]);
        }
        foreach (array_keys(\App\Models\Module::$availableModules) as $module) {
            $this->company->enableModule($module);
            $this->project->enableModule($module);
        }
        $this->admin = $this->user('company_admin');
        $this->project->update(['manager_id' => $this->admin->id]);
    }

    private function user(string $level): User
    {
        $user = User::create(['name' => ucfirst($level).' '.uniqid(), 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id,
            'user_type' => $level, 'is_active' => true, 'email_verified_at' => now(), 'bypass_2fa' => true]);

        return $user->fresh();
    }

    private function party(string $role, array $extra = []): ProjectParty
    {
        return ProjectParty::withoutGlobalScopes()->firstOrCreate(['cde_project_id' => $this->project->id, 'role' => $role, 'name' => ucfirst($role)], ['company_id' => $this->company->id] + $extra);
    }

    /** An external person of a party on the project (null = no organisation yet), signed in. */
    private function external(?string $role, string $level = 'external'): User
    {
        $user = $this->user($level);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $user->id, 'role' => 'member',
            'project_party_id' => $role ? $this->party($role)->id : null]);
        $this->actingAs($user);

        return $user;
    }

    private function page(string $class)
    {
        return Livewire::test($class, ['record' => $this->project->getRouteKey()]);
    }

    private function make(string $class, array $data, ?User $by = null)
    {
        return $class::withoutGlobalScopes()->create($data + ['company_id' => $this->company->id, 'cde_project_id' => $this->project->id]);
    }

    private function document(string $status, array $data = []): CdeDocument
    {
        return $this->make(CdeDocument::class, $data + ['title' => 'Doc '.$status, 'document_number' => 'D-'.uniqid(), 'status' => $status, 'uploaded_by' => $this->admin->id,
            'cde_folder_id' => \App\Models\CdeFolder::withoutGlobalScopes()->firstOrCreate(['cde_project_id' => $this->project->id, 'name' => 'Drawings'], ['company_id' => $this->company->id, 'created_by' => $this->admin->id])->id]);
    }

    // ─── 1. External level: their projects and nothing about the company ─────

    public function test_external_people_reach_only_their_projects(): void
    {
        $this->external('consultant');

        $this->get('/app')->assertRedirect(CdeProjectResource::getUrl('view', ['record' => $this->project]));
        $this->get(CdeProjectResource::getUrl('view', ['record' => $this->project]))->assertOk()
            ->assertDontSee('Secret tower')->assertDontSee('/app/invoices')->assertDontSee('/app/settings/users');
        $this->assertContains($this->get(CdeProjectResource::getUrl('view', ['record' => $this->otherProject]))->status(), [403, 404]);

        $this->assertSame([$this->project->id], CdeProject::pluck('id')->all(), 'also outside the project list');
    }

    public function test_every_company_page_refuses_external_people(): void
    {
        $this->external('main_contractor');
        $open = [];
        foreach (app('router')->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'filament.app.') || ! in_array('GET', $route->methods(), true) || $route->parameterNames() !== []) {
                continue;
            }
            if ($this->get($route->uri())->isOk()) {
                $open[] = str($name)->after('filament.app.')->toString();
            }
        }
        sort($open);
        $this->assertSame(['auth.profile', 'pages.active-sessions', 'pages.system-settings', 'resources.cde-projects.index'],
            array_values(array_diff($open, ['auth.login', 'auth.password-reset.request', 'auth.password-reset.reset', 'auth.email-verification.prompt'])));
    }

    public function test_the_api_and_company_records_are_closed_to_external_people(): void
    {
        Client::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Another client']);
        $invoice = $this->make(Invoice::class, ['cde_project_id' => $this->otherProject->id, 'invoice_number' => 'INV-X', 'issue_date' => now(), 'total_amount' => 5, 'status' => 'sent']);
        $user = $this->external('client');

        $this->assertSame(0, Client::count());
        $this->get(route('print.invoice', $invoice->id))->assertNotFound();
        $this->assertSame([], array_values(User::memberOf($this->company->id)->pluck('id')->diff([$user->id])->all()), 'the staff list is not for them');

        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->getJson('/api/v1/tasks')->assertForbidden();
        $this->getJson('/api/v1/offline-sync/workers')->assertForbidden();
        $this->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_the_external_role_can_only_view_projects(): void
    {
        $user = $this->external('client');
        app(CompanyMembership::class)->grant($user, $this->company, 'external');
        $this->assertEqualsCanonicalizing(['view_any_cde::project', 'view_cde::project'], $user->fresh()->getAllPermissions()->pluck('name')->all());
    }

    // ─── 2. Organisation on invitations ──────────────────────────────────────

    public function test_without_an_organisation_there_is_no_access_until_it_is_set(): void
    {
        $user = $this->external(null);
        $this->assertSame(0, CdeProjectResource::getEloquentQuery()->count());
        $this->assertFalse($user->can('view', $this->project));
        $this->get(CdeProjectResource::getUrl())->assertOk()->assertSee('Your access is not ready yet');

        $this->actingAs($this->admin);
        $party = $this->party('client');
        $this->page(DataHealthPage::class)->callAction('editParty', ['name' => 'Client', 'role' => 'client', 'member_ids' => [$user->id]], ['party' => $party->id])->assertHasNoActionErrors();
        $this->actingAs($user->fresh());
        $this->assertTrue($user->fresh()->can('view', $this->project->fresh()));
    }

    public function test_the_invitation_form_asks_for_the_organisation_and_creates_it(): void
    {
        $this->actingAs($this->admin);
        $invite = fn (array $data) => Livewire::test(ViewCdeProject::class, ['record' => $this->project->getRouteKey()])->callAction('invitePeople', $data + ['level' => 'external']);

        $invite(['emails' => 'one@ministry.example'])->assertHasActionErrors(['organisation']);
        $this->assertFalse(User::where('email', 'one@ministry.example')->exists());

        $invite(['emails' => 'one@ministry.example', 'organisation' => 'new', 'organisation_name' => 'Ministry of Works', 'organisation_role' => 'auditor'])->assertHasNoActionErrors();
        $invite(['emails' => 'two@ministry.example', 'organisation' => 'auditor|Ministry of Works'])->assertHasNoActionErrors();

        $party = ProjectParty::withoutGlobalScopes()->where('cde_project_id', $this->project->id)->sole();
        $this->assertSame(2, DB::table('cde_project_members')->where('project_party_id', $party->id)->where('role', 'viewer')->count());
        $this->assertSame('external', User::where('email', 'one@ministry.example')->value('user_type'));
    }

    public function test_an_invitation_sent_before_organisations_were_asked_gives_no_access(): void
    {
        $other = Company::create(['name' => 'Elsewhere', 'slug' => uniqid(), 'is_active' => true]);
        $person = User::create(['name' => 'Old', 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $other->id, 'user_type' => 'manager', 'is_active' => true]);
        $invitation = \App\Models\CompanyInvitation::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'user_id' => $person->id, 'level' => 'member',
            'projects' => [$this->project->id => 'member'], 'token' => uniqid(), 'invited_by' => $this->admin->id, 'expires_at' => now()->addDay()]);
        $this->assertTrue(app(TeamInvitations::class)->accept($invitation->refresh(), $person));
        app(CompanyMembership::class)->switchTo($person->fresh(), $this->company->id);

        $this->assertNull(app(ProjectResponsibilityMatrix::class)->userPartyRole($person->fresh(), $this->project));
        $this->actingAs($person->fresh());
        $this->assertSame(0, CdeProjectResource::getEloquentQuery()->count());
    }

    // ─── 3. Who can see what ─────────────────────────────────────────────────

    public function test_each_party_opens_only_its_part_of_the_project(): void
    {
        $closed = [
            'client' => ['rfi' => false, 'field', 'sheq', 'inventory', 'equipment', 'subcontractors', 'boq', 'bidding', 'reports', 'data-health'],
            'consultant' => ['inventory', 'bidding'],
            'supervisor' => ['inventory', 'subcontractors', 'contracts', 'boq', 'financials', 'bidding'],
            'main_contractor' => ['inventory', 'bidding'],
            'subcontractor' => ['inventory', 'equipment', 'contracts', 'boq', 'financials', 'bidding', 'reports', 'data-health'],
            'auditor' => ['inventory', 'subcontractors', 'contracts', 'boq', 'financials', 'bidding'],
            'other' => ['rfi', 'schedule', 'field', 'sheq', 'inventory', 'equipment', 'subcontractors', 'contracts', 'boq', 'financials', 'bidding', 'reports', 'data-health'],
        ];
        foreach ($closed as $role => $keys) {
            $keys = array_values(array_filter($keys));
            $user = $this->external($role);
            $menu = array_merge(...array_map('array_keys', array_values(ProjectNavigation::groups($this->project, $user))));
            $this->assertEqualsCanonicalizing($keys, array_values(array_diff(array_keys(array_merge(...array_values(ProjectNavigation::GROUPS))), $menu)), $role);
            foreach (ProjectNavigation::PAGES as $key => $classes) {
                if (in_array($key, ['settings', 'overview'], true)) {
                    continue;
                }
                $page = $this->page($classes[0]);
                in_array($key, $keys, true) ? $page->assertForbidden() : $page->assertOk();
            }
        }
    }

    public function test_the_client_sees_invoices_and_contract_sums_but_no_costs(): void
    {
        $this->make(Invoice::class, ['invoice_number' => 'INV-7', 'issue_date' => now(), 'total_amount' => 500, 'status' => 'sent']);
        $this->make(Expense::class, ['title' => 'Bitumen', 'amount' => 321, 'category' => 'materials', 'expense_date' => now(), 'status' => 'pending', 'recorded_by' => $this->admin->id]);
        $this->external('client');

        $this->page(Modules\FinancialsPage::class)->assertSee('INV-7')->assertDontSee('Net Balance')->assertDontSee('Financial analysis');
        Livewire::withQueryParams(['tab' => 'expenses'])->test(Modules\FinancialsPage::class, ['record' => $this->project->getRouteKey()])
            ->assertSet('activeTab', 'invoices')->assertDontSee('Bitumen');
        $this->page(Modules\FinancialsPage::class)->set('activeTab', 'expenses')->assertDontSee('Bitumen');
        $this->assertSame(0, Expense::count());
        $this->page(Modules\CostContractsPage::class)->assertOk();
        $this->page(ViewCdeProject::class)->assertDontSee('987,654')->assertDontSee('Budget');
    }

    public function test_auditors_see_finances_only_where_the_project_opens_them(): void
    {
        $this->external('auditor');
        $this->page(Modules\FinancialsPage::class)->assertForbidden();

        $this->actingAs($this->admin);
        $this->page(DataHealthPage::class)->callAction('responsibilityMatrix', ['see' => ['auditor' => ['see_schedule', 'see_contracts', 'see_costs']]])->assertHasNoActionErrors();
        $this->project->refresh();

        $user = $this->external('auditor');
        $this->page(Modules\FinancialsPage::class)->assertOk()->assertSee('Expenses');
        $matrix = app(ProjectResponsibilityMatrix::class);
        $this->assertFalse($matrix->can($user, $this->project, 'manage_commercial'), 'still read-only');
        $this->assertFalse($matrix->can($user, $this->project, 'see_site'), 'unticked');
    }

    public function test_costs_of_the_company_need_their_own_switch_for_external_people(): void
    {
        $matrix = app(ProjectResponsibilityMatrix::class);
        $external = $this->external('main_contractor');
        $staff = $this->external('main_contractor', 'member');
        $this->assertFalse($matrix->can($external, $this->project, 'see_costs'));
        $this->assertTrue($matrix->can($staff, $this->project, 'see_costs'));
        $this->project->update(['standards' => ['matrix' => ['main_contractor' => ['external_costs' => true]]]]);
        $this->assertTrue($matrix->can($external, $this->project->fresh(), 'see_costs'));
        $this->assertFalse($matrix->can($external, $this->project->fresh(), 'see_stock'), 'stock belongs to the company');
    }

    public function test_a_subcontractor_sees_its_own_work_and_what_was_sent_to_it(): void
    {
        $ours = Subcontractor::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Ours', 'status' => 'active']);
        $rival = Subcontractor::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Rival', 'status' => 'active']);
        $party = $this->party('subcontractor', ['subcontractor_id' => $ours->id]);
        foreach ([$ours, $rival] as $sub) {
            $this->make(SubcontractorPackage::class, ['subcontractor_id' => $sub->id, 'title' => $sub->name.' package', 'status' => 'awarded', 'contract_value' => 1000]);
        }
        $me = $this->external('subcontractor');
        $colleague = $this->external('subcontractor');
        $this->make(Task::class, ['title' => 'Mine', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $me->id]);
        $this->make(Task::class, ['title' => 'Colleague', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $colleague->id]);
        $this->make(Task::class, ['title' => 'Someone else', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $this->admin->id]);
        $this->make(Ncr::class, ['ncr_number' => 'NCR-1', 'title' => 'Rival NCR', 'type' => 'minor', 'severity' => 'minor', 'status' => 'open', 'reported_by' => $this->admin->id]);
        $this->make(Rfi::class, ['rfi_number' => 'RFI-0041', 'subject' => 'Hidden', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $this->admin->id]);

        $this->document('approved');
        $sent = $this->document('wip', ['title' => 'Sent to us']);
        $transmittal = $this->make(Transmittal::class, ['transmittal_number' => 'TR-1', 'subject' => 's', 'status' => 'sent', 'from_user_id' => $this->admin->id, 'to_organization' => 'Sub', 'project_party_id' => $party->id]);
        TransmittalItem::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'transmittal_id' => $transmittal->id, 'cde_document_id' => $sent->id, 'copies' => 1]);

        $this->actingAs($me);
        $this->assertSame(['Colleague', 'Mine'], Task::orderBy('title')->pluck('title')->all());
        $this->assertSame(['Ours package'], SubcontractorPackage::pluck('title')->all());
        $this->assertSame(['Sent to us'], CdeDocument::pluck('title')->all());
        $this->assertSame([0, 0], [Ncr::count(), Rfi::count()]);
        $this->page(Modules\SubcontractorPage::class)->assertSee('Ours package')->assertDontSee('Rival');
        $this->page(Modules\CdePage::class)->call('downloadDocument', CdeDocument::withoutGlobalScopes()->where('status', 'approved')->value('id'))->assertNotified('Document not found');
        $this->assertCount(0, (new JumpToSearchProvider)->records('RFI-0041'));

        // A new RFI still gets the next free number, though they cannot see the others.
        $this->page(Modules\RfiSubmittalPage::class)->mountAction('createRfi')->assertActionDataSet(['rfi_number' => 'RFI-0042']);
    }

    public function test_progress_on_a_hidden_schedule_still_adds_up(): void
    {
        $me = $this->external('subcontractor');
        $phase = $this->make(Task::class, ['title' => 'Phase', 'status' => 'to_do', 'priority' => 'medium', 'is_summary' => true, 'assigned_to' => $this->admin->id]);
        $mine = $this->make(Task::class, ['title' => 'Mine', 'status' => 'to_do', 'priority' => 'medium', 'parent_id' => $phase->id, 'assigned_to' => $me->id]);
        $this->make(Task::class, ['title' => 'Other', 'status' => 'to_do', 'priority' => 'medium', 'parent_id' => $phase->id, 'assigned_to' => $this->admin->id]);
        $this->page(Modules\TaskWorkflowPage::class)->call('openProgressModal', $mine->id)->set('progressTask.progress_percent', 100)->call('submitProgress');
        $this->assertSame(50, (int) Task::withoutGlobalScopes()->find($phase->id)->progress_percent);
    }

    public function test_totals_count_only_what_the_person_sees(): void
    {
        foreach (['A', 'B'] as $title) {
            $this->make(Task::class, ['title' => $title, 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $this->admin->id, 'estimated_hours' => 40]);
        }
        $this->make(\App\Models\WorkOrder::class, ['wo_number' => 'WO-1', 'title' => 'x', 'status' => 'pending', 'priority' => 'medium', 'assigned_to' => $this->admin->id]);
        $this->make(\App\Models\SafetyIncident::class, ['incident_number' => 'INC-1', 'title' => 'x', 'description' => 'x', 'type' => 'near_miss', 'severity' => 'minor', 'status' => 'reported', 'incident_date' => now(), 'reported_by' => $this->admin->id]);
        $total = fn (string $class) => $this->page($class)->instance()->getStats()[0]['value'];
        $pages = [Modules\TaskWorkflowPage::class, Modules\CoreFsmPage::class, Modules\SheqPage::class];

        $me = $this->external('subcontractor');
        $this->make(Task::class, ['title' => 'Mine', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $me->id]);
        $this->assertSame([1, 0, 0], array_map(fn ($p) => (int) $total($p), $pages));
        $this->assertSame(['tasks_total' => 1, 'wo_total' => 0], array_intersect_key($this->page(Modules\TaskWorkflowPage::class)->instance()->getScheduleStats(), ['tasks_total' => 1, 'wo_total' => 1]));

        $this->external('consultant');
        $this->assertSame([3, 1, 1], array_map(fn ($p) => (int) $total($p), $pages));
    }

    public function test_only_people_who_see_the_whole_schedule_change_it_as_a_whole(): void
    {
        $me = $this->external('subcontractor');
        $task = $this->make(Task::class, ['title' => 'Mine', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $me->id, 'start_date' => '2026-12-01', 'due_date' => '2026-12-05']);
        $this->page(Modules\TaskWorkflowPage::class)->assertSee('New Task')->assertDontSeeHtml('wire:click="doSaveBaseline"')->assertDontSeeHtml('wire:click="doRebuildWbs"')
            ->call('doSaveBaseline')->call('openImportMspModal')->assertSet('showImportMspModal', false);
        $this->assertNull($task->fresh()->baseline_start);

        $this->external('main_contractor');
        $this->page(Modules\TaskWorkflowPage::class)->assertSeeHtml('wire:click="doSaveBaseline"')->call('doSaveBaseline');
        $this->assertNotNull($task->fresh()->baseline_start);
    }

    public function test_unsent_drafts_stay_with_those_who_prepare_them(): void
    {
        $contract = Contract::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'contract_number' => 'C-1', 'title' => 'Main', 'type' => 'main', 'status' => 'active', 'original_value' => 1000]);
        foreach (['draft' => 700, 'sent' => 500] as $status => $amount) {
            $this->make(Invoice::class, ['invoice_number' => 'INV-'.$status, 'issue_date' => now(), 'total_amount' => $amount, 'status' => $status, 'created_by' => $this->admin->id]);
            $this->make(ChangeOrder::class, ['contract_id' => $contract->id, 'co_number' => 'CO-'.$status, 'title' => $status, 'status' => $status === 'sent' ? 'submitted' : 'draft', 'requested_by' => $this->admin->id]);
        }
        $this->external('client');
        $this->assertSame([['INV-sent'], ['CO-sent']], [Invoice::pluck('invoice_number')->all(), ChangeOrder::pluck('co_number')->all()]);
        $this->assertStringContainsString('500', $this->page(Modules\FinancialsPage::class)->instance()->getStats()[0]['full_value']);

        $this->external('main_contractor');
        $this->assertSame([2, 2], [Invoice::count(), ChangeOrder::count()]);
    }

    public function test_people_who_cannot_upload_are_not_offered_document_buttons(): void
    {
        \App\Models\CdeFolder::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => 'Drawings', 'created_by' => $this->admin->id]);
        $this->external('client');
        $this->page(Modules\CdePage::class)->assertSee('Drawings')->assertDontSeeHtml("mountAction('uploadDocument')")->assertDontSeeHtml('openNewFolderModal(')->assertDontSeeHtml('deleteFolder(');
        $this->external('main_contractor');
        $this->page(Modules\CdePage::class)->assertSeeHtml("mountAction('uploadDocument')")->assertSeeHtml('deleteFolder(');
    }

    public function test_links_in_emails_open_the_project_page_for_external_people(): void
    {
        $task = $this->make(Task::class, ['title' => 'Mine', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $this->external('subcontractor')->id]);
        $this->get(\App\Filament\App\Resources\TaskResource::getUrl('view', ['record' => $task]))
            ->assertRedirect(CdeProjectResource::getUrl('module-task-workflow', ['record' => $this->project]));
    }

    public function test_own_staff_without_a_party_keep_seeing_the_whole_project(): void
    {
        $staff = $this->external(null, 'member');
        $matrix = app(ProjectResponsibilityMatrix::class);
        foreach (array_keys(ProjectResponsibilityMatrix::SEES) as $permission) {
            $this->assertTrue($matrix->can($staff, $this->project, $permission), $permission);
        }
    }

    public function test_a_client_portal_login_counts_as_the_client(): void
    {
        $user = $this->external(null, 'client');
        $this->make(Invoice::class, ['invoice_number' => 'INV-9', 'issue_date' => now(), 'total_amount' => 500, 'status' => 'sent']);
        $matrix = app(ProjectResponsibilityMatrix::class);
        $this->assertFalse($matrix->can($user, $this->project, 'see_costs'));

        Filament::setCurrentPanel('client');
        $this->assertSame(['INV-9'], \App\Filament\Client\Resources\ClientInvoiceResource::getEloquentQuery()->pluck('invoice_number')->all());
        $this->assertSame([$this->project->id], \App\Filament\Client\Resources\ClientProjectResource::getEloquentQuery()->pluck('id')->all());
    }

    // ─── 4. Approval belongs to reviewers ────────────────────────────────────

    public function test_only_reviewers_approve_or_publish_documents(): void
    {
        $this->external('main_contractor');
        $doc = $this->document('under_review', ['uploaded_by' => auth()->id()]);
        $page = $this->page(Modules\CdePage::class);
        foreach (['approved', 'published', 'revision', 'archived', 'made-up'] as $status) {
            $page->call('updateDocumentStatus', $doc->id, $status);
            $this->assertSame('under_review', $doc->fresh()->status, $status);
        }
        $this->assertSame(['wip', 'draft', 'under_review'], array_keys($page->instance()->documentStatusChoices('under_review')));

        $this->external('consultant');
        $this->page(Modules\CdePage::class)->call('updateDocumentStatus', $doc->id, 'approved');
        $this->assertSame('approved', $doc->fresh()->status);
    }

    public function test_approvals_through_the_api_follow_the_same_rules(): void
    {
        $doc = $this->document('under_review');
        $documents = "/api/v1/projects/{$this->project->getRouteKey()}/documents";
        $diary = $this->make(\App\Models\DailySiteDiary::class, ['diary_date' => '2026-12-01', 'prepared_by' => $this->admin->id, 'work_performed' => 'x']);
        $as = function (string $party): void {
            $user = $this->external($party, 'member');
            foreach (['documents.approve', 'documents.create', 'documents.update', 'field_logs.approve'] as $name) {
                $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
            }
            \Laravel\Sanctum\Sanctum::actingAs($user->fresh());
        };

        $as('main_contractor');
        $this->postJson("{$documents}/{$doc->getRouteKey()}/approve")->assertForbidden();
        $this->postJson("{$documents}/{$doc->getRouteKey()}/reject", ['reason' => 'x'])->assertForbidden();
        $this->postJson($documents, ['document_number' => 'D-9', 'title' => 'Self-approved', 'status' => 'approved'])->assertForbidden();
        $this->postJson("/api/v1/site-diaries/{$diary->getRouteKey()}/approve")->assertForbidden();
        $rfi = $this->make(Rfi::class, ['rfi_number' => 'RFI-1', 'subject' => 'Q', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $this->admin->id]);
        $submittal = $this->make(Submittal::class, ['submittal_number' => 'SUB-1', 'title' => 'Steel', 'type' => array_key_first(Submittal::$types), 'status' => 'pending', 'submitted_by' => $this->admin->id]);
        $project = "/api/v1/projects/{$this->project->getRouteKey()}";
        $this->postJson("{$project}/rfis/{$rfi->getRouteKey()}/answer", ['answer' => 'Yes'])->assertForbidden();
        $this->postJson("{$project}/submittals/{$submittal->getRouteKey()}/review", ['decision' => 'approved'])->assertForbidden();
        $this->assertSame(['under_review', 'open', 'pending'], [$doc->fresh()->status, $rfi->fresh()->status, $submittal->fresh()->status]);
        $this->assertNull($diary->fresh()->approved_by);

        $as('consultant');
        $this->postJson("{$documents}/{$doc->getRouteKey()}/approve")->assertSuccessful();
        $this->postJson("/api/v1/site-diaries/{$diary->getRouteKey()}/approve")->assertSuccessful();
        $this->postJson("{$project}/rfis/{$rfi->getRouteKey()}/answer", ['answer' => 'Yes'])->assertSuccessful();
        $this->postJson("{$project}/submittals/{$submittal->getRouteKey()}/review", ['decision' => 'approved'])->assertSuccessful();
        $this->assertSame('approved', $doc->fresh()->status);
        $this->assertNotNull($diary->fresh()->approved_by);
    }

    public function test_read_only_people_cannot_write_site_records_through_the_api(): void
    {
        $write = function (string $party): array {
            $user = $this->external($party, 'member');
            foreach (['safety.create', 'field_logs.create'] as $name) {
                $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
            }
            \Laravel\Sanctum\Sanctum::actingAs($user->fresh());

            return [
                $this->postJson('/api/v1/site-diaries', ['cde_project_id' => $this->project->id, 'diary_date' => '2026-12-02', 'work_performed' => 'x'])->status(),
                $this->postJson('/api/v1/safety-incidents', ['cde_project_id' => $this->project->id, 'title' => 'x', 'description' => 'x', 'incident_date' => '2026-12-02', 'severity' => 'low'])->status(),
            ];
        };
        $this->assertSame([403, 403], $write('auditor'));
        $this->assertSame([201, 201], $write('main_contractor'));
    }

    /** Signs in to the API as a person of the party, with the company permissions these pages need. */
    private function apiAs(string $party): User
    {
        $user = $this->external($party, 'member');
        foreach (['quality.view', 'quality.create', 'quality.update', 'quality.delete', 'documents.view', 'documents.create', 'documents.update', 'documents.delete'] as $name) {
            $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
        }
        \Laravel\Sanctum\Sanctum::actingAs($user = $user->fresh());

        return $user;
    }

    public function test_an_ncr_goes_from_report_to_closed_through_the_api(): void
    {
        $url = "/api/v1/projects/{$this->project->getRouteKey()}/ncrs";
        $doc = $this->document('under_review');
        // Numbers are unique per company, so another project's NCRs count too.
        Ncr::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $this->otherProject->id, 'ncr_number' => 'NCR-0001', 'title' => 'Other', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'status' => 'open']);

        $contractor = $this->apiAs('main_contractor');
        $id = $this->postJson($url, ['title' => 'Cracked slab', 'cde_document_id' => $doc->id, 'assigned_to' => $contractor->id])
            ->assertCreated()->assertJsonPath('data.ncr_number', 'NCR-0002')->json('data.id');
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("{$url}/{$id}")->assertOk()->assertJsonPath('data.title', 'Cracked slab');
        $this->putJson("{$url}/{$id}", ['severity' => 'major'])->assertOk()->assertJsonPath('data.severity', 'major');
        $this->postJson("{$url}/{$id}/corrective-action", ['corrective_action' => 'Too early'])->assertUnprocessable();
        $this->postJson("{$url}/{$id}/investigate", ['root_cause' => 'Curing'])->assertOk()->assertJsonPath('data.status', 'investigating');
        $this->postJson("{$url}/{$id}/corrective-action", ['corrective_action' => 'Recast'])->assertOk()->assertJsonPath('data.status', 'corrective_action');
        $this->postJson("{$url}/{$id}/verify", ['verification_notes' => 'Fine'])->assertForbidden();

        $consultant = $this->apiAs('consultant');
        $this->postJson("{$url}/{$id}/verify", ['verification_notes' => 'Fine'])->assertOk()->assertJsonPath('data.verified_by', $consultant->id);
        $this->apiAs('main_contractor');
        $this->putJson("{$url}/{$id}", ['cde_document_id' => null])->assertUnprocessable();
        \Laravel\Sanctum\Sanctum::actingAs($consultant);
        $this->postJson("{$url}/{$id}/close", ['closure_notes' => 'Done'])->assertOk()->assertJsonPath('data.closure_notes', 'Done');
        $this->assertSame('approved', $doc->fresh()->status);
        $this->deleteJson("{$url}/{$id}")->assertUnprocessable();
        $this->apiAs('main_contractor');
        $this->putJson("{$url}/{$id}", ['title' => 'Rewritten'])->assertUnprocessable();
        $this->assertSame('Cracked slab', Ncr::withoutGlobalScopes()->find($id)->title);
    }

    public function test_closing_an_ncr_does_not_approve_its_document_for_someone_who_may_not(): void
    {
        $doc = $this->document('under_review');
        $ncr = $this->make(Ncr::class, ['ncr_number' => 'NCR-1', 'title' => 'x', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'status' => 'verified', 'verification_notes' => 'ok', 'cde_document_id' => $doc->id]);
        $this->project->update(['standards' => ['matrix' => ['consultant' => ['approve_document' => false]]]]);
        $this->apiAs('consultant');
        $this->postJson("/api/v1/projects/{$this->project->getRouteKey()}/ncrs/{$ncr->getRouteKey()}/close", ['closure_notes' => 'Done'])->assertOk();
        $this->assertSame(['closed', 'under_review'], [$ncr->fresh()->status, $doc->fresh()->status]);
    }

    public function test_closing_an_ncr_on_the_web_approves_its_document_only_for_a_reviewer(): void
    {
        $verified = function (): array {
            $doc = $this->document('under_review');

            return [$this->make(Ncr::class, ['ncr_number' => 'NCR-'.uniqid(), 'title' => 'x', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'status' => 'verified', 'verification_notes' => 'ok', 'cde_document_id' => $doc->id]), $doc];
        };
        $close = function (array $one, array $many): array {
            $this->page(Modules\SheqPage::class)->set('activeTab', 'ncrs')->call('$refresh')
                ->callTableAction('closeNcr', $one[0], ['closure_notes' => 'Done'])->assertHasNoTableActionErrors()
                ->callTableBulkAction('bulkCloseNcr', [$many[0]]);

            return [$one[0]->fresh()->status, $one[1]->fresh()->status, $many[0]->fresh()->status, $many[1]->fresh()->status];
        };

        $this->external('consultant');
        $this->assertSame(['closed', 'approved', 'closed', 'approved'], $close($verified(), $verified()));

        $this->project->update(['standards' => ['matrix' => ['consultant' => ['approve_document' => false]]]]);
        ProjectResponsibilityMatrix::forget();
        \App\Services\ProjectVisibility::forget();
        $this->assertSame(['closed', 'under_review', 'closed', 'under_review'], $close($verified(), $verified()));
    }

    public function test_a_document_submission_is_sent_reviewed_and_kept_through_the_api(): void
    {
        $url = "/api/v1/projects/{$this->project->getRouteKey()}/document-submissions";
        $doc = $this->document('under_review');

        // A subcontractor keeps seeing the submission it created.
        $this->apiAs('subcontractor');
        $id = $this->postJson($url, ['title' => 'Method statement', 'stage' => 'construction'])->assertCreated()->json('data.id');
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson("{$url}/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->postJson("{$url}/{$id}/approve")->assertForbidden();
        $this->putJson("{$url}/{$id}", ['title' => 'Swapped during review'])->assertUnprocessable();
        $this->deleteJson("{$url}/{$id}")->assertUnprocessable();

        $this->apiAs('consultant');
        $this->postJson("{$url}/{$id}/reject", ['rejection_reason' => 'Incomplete'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->putJson("{$url}/{$id}", ['cde_document_id' => $doc->id])->assertOk();
        $this->postJson("{$url}/{$id}/submit")->assertOk();
        $this->postJson("{$url}/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('approved', $doc->fresh()->status);
        $this->putJson("{$url}/{$id}", ['title' => 'Rewritten'])->assertUnprocessable();
        $this->deleteJson("{$url}/{$id}")->assertUnprocessable();

        $this->apiAs('auditor');
        $this->getJson($url)->assertOk();
        $this->postJson($url, ['title' => 'x', 'stage' => 'design'])->assertForbidden();
    }

    public function test_ncrs_and_submissions_cannot_point_outside_the_project_or_company(): void
    {
        $foreign = $this->document('under_review');
        DB::table('cde_documents')->where('id', $foreign->id)->update(['cde_project_id' => $this->otherProject->id]);
        $otherCompany = Company::create(['name' => 'Rival '.uniqid(), 'slug' => 'rival-'.uniqid(), 'is_active' => true]);
        $stranger = User::create(['name' => 'Stranger', 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $otherCompany->id, 'user_type' => 'member', 'is_active' => true]);
        $ncr = $this->make(Ncr::class, ['ncr_number' => 'NCR-1', 'title' => 'x', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'status' => 'open']);
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);

        $url = "/api/v1/projects/{$this->project->getRouteKey()}";
        $this->postJson("{$url}/ncrs", ['title' => 'x', 'cde_document_id' => $foreign->id])->assertJsonValidationErrors('cde_document_id');
        $this->postJson("{$url}/ncrs", ['title' => 'x', 'assigned_to' => $stranger->id])->assertJsonValidationErrors('assigned_to');
        $this->postJson("{$url}/ncrs", ['title' => 'x', 'ncr_number' => 'NCR-1'])->assertJsonValidationErrors('ncr_number');
        $this->postJson("{$url}/document-submissions", ['title' => 'x', 'stage' => 'design', 'cde_document_id' => $foreign->id])->assertJsonValidationErrors('cde_document_id');
        $this->getJson("/api/v1/projects/{$this->otherProject->getRouteKey()}/ncrs/{$ncr->getRouteKey()}")->assertNotFound();
    }

    public function test_an_overdue_submission_can_still_be_sent_and_reviewed(): void
    {
        $this->apiAs('consultant');
        $submission = $this->make(\App\Models\DocumentSubmission::class, ['title' => 'x', 'stage' => 'design', 'status' => 'overdue', 'due_date' => '2026-12-01']);
        $url = "/api/v1/projects/{$this->project->getRouteKey()}/document-submissions/{$submission->getRouteKey()}";
        $this->postJson("{$url}/approve")->assertUnprocessable();
        $this->postJson("{$url}/submit")->assertOk();
        $submission->fresh()->update(['status' => 'overdue']);
        $this->putJson($url, ['title' => 'Changed'])->assertUnprocessable();
        $this->postJson("{$url}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_staff_who_are_not_on_the_project_cannot_read_its_ncrs_or_submissions(): void
    {
        $ncr = $this->make(Ncr::class, ['ncr_number' => 'NCR-1', 'title' => 'x', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'status' => 'open']);
        $submission = $this->make(\App\Models\DocumentSubmission::class, ['title' => 'x', 'stage' => 'design', 'status' => 'pending']);
        $user = $this->user('member');
        foreach (['quality.view', 'documents.view'] as $name) {
            $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
        }
        \Laravel\Sanctum\Sanctum::actingAs($user->fresh());
        $url = "/api/v1/projects/{$this->project->getRouteKey()}";
        foreach (['ncrs', "ncrs/{$ncr->getRouteKey()}", 'document-submissions', "document-submissions/{$submission->getRouteKey()}"] as $path) {
            $this->getJson("{$url}/{$path}")->assertForbidden();
        }
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        $this->getJson("{$url}/ncrs")->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_staff_read_project_records_through_the_api_only_on_their_projects(): void
    {
        $by = $this->admin->id;
        $records = [
            'documents' => $this->document('approved'),
            'rfis' => $this->make(Rfi::class, ['rfi_number' => 'RFI-1', 'subject' => 'x', 'question' => 'x', 'raised_by' => $by, 'status' => 'open', 'priority' => 'medium']),
            'submittals' => $this->make(Submittal::class, ['submittal_number' => 'SUB-1', 'title' => 'x', 'type' => array_key_first(Submittal::$types), 'submitted_by' => $by, 'status' => 'pending']),
            'tasks' => $this->make(Task::class, ['title' => 'x', 'status' => 'todo', 'priority' => 'medium', 'created_by' => $by]),
            'work-orders' => $this->make(\App\Models\WorkOrder::class, ['wo_number' => 'WO-1', 'title' => 'x', 'status' => 'draft', 'priority' => 'medium', 'created_by' => $by]),
        ];
        $general = Task::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'title' => 'No project', 'status' => 'todo', 'priority' => 'medium', 'created_by' => $by]);
        $url = "/api/v1/projects/{$this->project->getRouteKey()}";
        $staff = $this->user('member');
        foreach (['projects.view', 'documents.view', 'tasks.view', 'work_orders.view'] as $name) {
            $staff->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
        }
        $check = function (User $user, int $status, int $listed) use ($records, $url, $general): void {
            \Laravel\Sanctum\Sanctum::actingAs($user->fresh());
            foreach ($records as $path => $record) {
                $this->assertSame($status, $this->getJson("{$url}/{$path}")->status(), $path);
                $this->assertSame($status, $this->getJson("{$url}/{$path}/{$record->getRouteKey()}")->status(), $path.' record');
            }
            $this->getJson("{$url}/stats")->assertStatus($status);
            foreach (['documents', 'drawings', 'rfis'] as $path) {
                $this->getJson("/api/v1/{$path}")->assertOk()->assertJsonPath('meta.total', $listed);
            }
            $this->getJson('/api/v1/tasks')->assertOk()->assertJsonPath('meta.total', $listed + 1)->assertSee($general->title);
        };

        $check($staff, 403, 0);
        $check($this->admin, 200, 1);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $staff->id, 'role' => 'member']);
        $check($staff, 200, 1);
    }

    public function test_the_api_opens_and_changes_projects_only_for_people_on_them(): void
    {
        $url = "/api/v1/projects/{$this->project->getRouteKey()}";
        $as = function (User $user): User {
            foreach (['view', 'create', 'update', 'delete'] as $action) {
                $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate("projects.{$action}", 'web'));
            }
            \Laravel\Sanctum\Sanctum::actingAs($user = $user->fresh());

            return $user;
        };

        $outsider = $as($this->user('member'));
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['manager_id' => $outsider->id])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->postJson('/api/v1/projects', ['name' => 'Own '.uniqid()])->assertCreated();
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('meta.total', 1);

        $as($this->external('auditor', 'member'));
        $this->getJson($url)->assertOk();
        $this->putJson($url, ['name' => 'x'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->assertSame([$this->admin->id, 'Bridge'], [(int) $this->project->fresh()->manager_id, $this->project->fresh()->name]);

        $as($this->external('main_contractor', 'member'));
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('meta.total', 1);
        $this->putJson($url, ['name' => 'Bridge 2'])->assertOk()->assertJsonPath('data.name', 'Bridge 2');

        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('meta.total', 3);
    }

    /** Staff with every company permission for tasks and work orders. */
    private function taskStaff(?string $role = null, bool $onProject = true): User
    {
        $user = $onProject ? $this->external($role, 'member') : $this->user('member');
        foreach (['task', 'work::order'] as $on) {
            foreach (['view_any', 'view', 'create', 'update', 'delete'] as $action) {
                $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate("{$action}_{$on}", 'web'));
            }
        }
        $this->actingAs($user = $user->fresh());
        \App\Services\ProjectVisibility::forget();

        return $user;
    }

    public function test_company_task_and_work_order_pages_follow_the_project_rule(): void
    {
        $by = $this->admin->id;
        $records = fn (array $data): array => [
            [TaskResource::class, TaskPages\ListTasks::class, Task::withoutGlobalScopes()->create($data + ['company_id' => $this->company->id, 'title' => 'T', 'status' => 'to_do', 'priority' => 'medium', 'created_by' => $by])],
            [WorkOrderResource::class, WorkOrderPages\ListWorkOrders::class, \App\Models\WorkOrder::withoutGlobalScopes()->create($data + ['company_id' => $this->company->id, 'wo_number' => 'WO-'.uniqid(), 'title' => 'W', 'status' => 'pending', 'priority' => 'medium', 'created_by' => $by])],
        ];
        $onProject = $records(['cde_project_id' => $this->project->id]);
        $general = $records([]);
        $tiles = fn (): array => array_map(fn ($tile) => $tile['open'], array_intersect_key((new \App\Filament\App\Widgets\TenantDashboardOverview)->getViewData()['stats'], ['tasks' => 1, 'workOrders' => 1]));

        // Not on the project: only the records without a project.
        $this->taskStaff(onProject: false);
        foreach ($onProject as $i => [$resource, $list, $record]) {
            Livewire::test($list)->assertCanSeeTableRecords([$general[$i][2]])->assertCanNotSeeTableRecords([$record]);
            $this->assertContains($this->get($resource::getUrl('view', ['record' => $record]))->status(), [403, 404]);
            $this->assertContains($this->get($resource::getUrl('edit', ['record' => $record]))->status(), [403, 404]);
            $this->get($resource::getUrl('edit', ['record' => $general[$i][2]]))->assertOk();
        }
        $this->assertSame(['tasks' => 1, 'workOrders' => 1], $tiles());

        // An auditor reads, and changes nothing.
        $this->taskStaff('auditor');
        foreach ($onProject as [$resource, $list, $record]) {
            $page = Livewire::test($list)->assertCanSeeTableRecords([$record])->assertTableActionHidden('edit', $record);
            $this->assertFalse(auth()->user()->can('update', $record));
            Livewire::test($resource::getPages()['edit']->getPage(), ['record' => $record->getRouteKey()])->assertForbidden();
            $page->callTableBulkAction('delete', [$record]);
            $this->assertNotSoftDeleted($record);
        }
        Livewire::test(WorkOrderPages\ListWorkOrders::class)->assertTableActionHidden('approve', $onProject[1][2]);
        $this->assertSame([], TaskResource::projectOptions());

        // Own staff on the project work as before.
        $this->taskStaff();
        foreach ($onProject as [$resource, $list, $record]) {
            Livewire::test($list)->assertCanSeeTableRecords([$record])->assertTableActionVisible('edit', $record);
            Livewire::test($resource::getPages()['edit']->getPage(), ['record' => $record->getRouteKey()])->assertOk();
        }
        $this->assertSame([$this->project->id], array_keys(TaskResource::projectOptions()));
        $this->assertSame(['tasks' => 2, 'workOrders' => 2], $tiles());
        Livewire::test(WorkOrderPages\ListWorkOrders::class)->callTableAction('approve', $onProject[1][2]);
        $this->assertSame('approved', $onProject[1][2]->fresh()->status);
        Livewire::test(TaskPages\ListTasks::class)->callTableBulkAction('delete', [$onProject[0][2]]);
        $this->assertSoftDeleted($onProject[0][2]);
    }

    public function test_tasks_and_work_orders_are_given_only_to_people_who_can_open_the_project(): void
    {
        $outside = $this->user('member');
        $pending = $this->user('member');
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $pending->id, 'role' => 'pending']);
        $noOrganisation = $this->external(null);
        $gone = $this->external(null, 'member');
        $gone->update(['is_active' => false]);
        $manager = $this->user('member');
        $this->project->update(['manager_id' => $manager->id]);
        $may = [$this->admin->id, $manager->id, $this->external(null, 'member')->id, $this->external('subcontractor')->id];

        // The list is exactly the people for whom the project opens.
        $this->actingAs($this->admin);
        $visibility = app(\App\Services\ProjectVisibility::class);
        $this->assertEqualsCanonicalizing($may, $visibility->assignable($this->company->id, $this->project->id)->pluck('id')->all());
        foreach (User::memberOf($this->company->id)->where('is_active', true)->get() as $user) {
            $this->assertSame($user->canManageCompany() || $visibility->isOpen($user, $this->project), in_array($user->id, $may), $user->name);
        }

        // Project page: new work only for them, and an earlier assignee does not block other edits.
        $old = $this->make(Task::class, ['title' => 'Old', 'status' => 'to_do', 'priority' => 'medium', 'assigned_to' => $outside->id]);
        $this->page(Modules\TaskWorkflowPage::class)
            ->call('openEditTaskModal', $old->id)->set('editTask.title', 'Renamed')->call('submitEditTask')->assertHasNoErrors()
            ->call('openEditTaskModal', $old->id)->set('editTask.assigned_to', $noOrganisation->id)->call('submitEditTask')->assertHasErrors('editTask.assigned_to');
        $this->assertSame(['Renamed', $outside->id], [$old->fresh()->title, (int) $old->fresh()->assigned_to]);
        $order = $this->make(\App\Models\WorkOrder::class, ['wo_number' => 'WO-1', 'title' => 'x', 'status' => 'pending', 'priority' => 'medium']);
        $this->page(Modules\CoreFsmPage::class)->callTableAction('assign', $order, ['assigned_to' => $outside->id])->assertHasTableActionErrors(['assigned_to']);
        $this->page(Modules\CoreFsmPage::class)->callTableAction('assign', $order, ['assigned_to' => $manager->id])->assertHasNoTableActionErrors();

        // Company page: depends on the chosen project; without one, anyone in the company.
        $create = fn (array $data) => Livewire::test(TaskPages\CreateTask::class)->fillForm($data + ['title' => 'New', 'assigned_to' => $outside->id])->call('create');
        $create(['cde_project_id' => $this->project->id])->assertHasFormErrors(['assigned_to']);
        $create([])->assertHasNoFormErrors();
        $create(['cde_project_id' => $this->project->id, 'assigned_to' => $manager->id])->assertHasNoFormErrors();
        Livewire::test(TaskPages\EditTask::class, ['record' => $old->getRouteKey()])->fillForm(['title' => 'Again'])->call('save')->assertHasNoFormErrors();
        Livewire::test(TaskPages\EditTask::class, ['record' => $old->getRouteKey()])->fillForm(['cde_project_id' => $this->otherProject->id])->call('save')->assertHasFormErrors(['assigned_to']);

        // API and offline devices.
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        foreach (['tasks', 'work-orders'] as $path) {
            $url = "/api/v1/projects/{$this->project->getRouteKey()}/{$path}";
            $this->postJson($url, ['title' => 'x', 'assigned_to' => $outside->id])->assertJsonValidationErrors('assigned_to');
            $this->postJson($url, ['title' => 'x', 'assigned_to' => $manager->id])->assertCreated();
            $sync = fn (array $data, ?int $id = null) => $this->postJson('/api/v1/offline-sync/generic', ['resource' => $path, 'action' => $id ? 'update' : 'create', 'record_id' => $id, 'data' => $data]);
            $sync(['title' => 'x', 'cde_project_id' => $this->project->id, 'assigned_to' => $outside->id])->assertUnprocessable();
            $id = $sync(['title' => 'x', 'assigned_to' => $outside->id])->assertCreated()->json('id');
            $sync(['title' => 'y', 'assigned_to' => $outside->id], $id)->assertOk();
            $sync(['cde_project_id' => $this->project->id], $id)->assertUnprocessable();
            $sync(['cde_project_id' => $this->project->id, 'assigned_to' => $manager->id], $id)->assertOk();
        }
    }

    public function test_other_project_records_are_given_only_to_people_who_can_open_the_project(): void
    {
        $outside = $this->user('member');
        $inside = $this->external(null, 'member');
        $this->actingAs($this->admin);
        $common = ['title' => 'x', 'status' => 'open'];
        $ncr = $this->make(Ncr::class, $common + ['ncr_number' => 'NCR-1', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'assigned_to' => $outside->id]);
        $snag = $this->make(\App\Models\SnagItem::class, $common + ['snag_number' => 'S-1', 'reported_by' => $this->admin->id, 'severity' => 'minor', 'category' => array_key_first(\App\Models\SnagItem::$categories)]);
        $rfi = $this->make(Rfi::class, ['rfi_number' => 'RFI-1', 'subject' => 'x', 'question' => 'x', 'raised_by' => $this->admin->id, 'status' => 'open', 'priority' => 'medium', 'assigned_to' => $outside->id]);
        $submittal = $this->make(Submittal::class, ['submittal_number' => 'SUB-1', 'title' => 'x', 'type' => array_key_first(Submittal::$types), 'submitted_by' => $this->admin->id, 'status' => 'pending']);

        // [page, tab property, tab, action, record, field, already with someone outside]
        foreach ([
            [Modules\SheqPage::class, 'ncrs', 'editNcr', $ncr, 'assigned_to', true],
            [Modules\SheqPage::class, 'snags', 'editSnag', $snag, 'assigned_to', false],
            [Modules\RfiSubmittalPage::class, 'rfis', 'edit_rfi', $rfi, 'assigned_to', true],
            [Modules\RfiSubmittalPage::class, 'submittals', 'edit_submittal', $submittal, 'reviewer_id', false],
        ] as [$class, $tab, $action, $record, $field, $hasIt]) {
            $save = fn (array $data) => $this->page($class)->set('activeTab', $tab)->call('$refresh')->callTableAction($action, $record->fresh(), $data);
            $hasIt
                ? $save(['title' => 'Renamed', 'subject' => 'Renamed'])->assertHasNoTableActionErrors()
                : $save([$field => $outside->id])->assertHasTableActionErrors([$field]);
            $save([$field => $inside->id])->assertHasNoTableActionErrors();
            $this->assertSame($inside->id, (int) $record->fresh()->{$field}, $action);
            $save([$field => $outside->id])->assertHasTableActionErrors([$field]);
        }
        $this->page(Modules\CdePage::class)->callAction('createRfi', ['rfi_number' => 'RFI-9', 'subject' => 'x', 'question' => 'x', 'priority' => 'medium', 'assigned_to' => $outside->id])->assertHasActionErrors(['assigned_to']);

        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        $url = "/api/v1/projects/{$this->project->getRouteKey()}";
        foreach ([
            ['ncrs', 'assigned_to', ['title' => 'x']],
            ['rfis', 'assigned_to', ['subject' => 'x', 'question' => 'x']],
            ['submittals', 'reviewer_id', ['title' => 'x', 'type' => array_key_first(Submittal::$types)]],
        ] as [$path, $field, $data]) {
            $this->postJson("{$url}/{$path}", $data + [$field => $outside->id])->assertJsonValidationErrors($field);
            $this->postJson("{$url}/{$path}", $data + [$field => $inside->id])->assertCreated();
        }
        $sync = fn (int $id) => $this->postJson('/api/v1/offline-sync/generic', ['resource' => 'snag-items', 'action' => 'create', 'data' => ['title' => 'x', 'cde_project_id' => $this->project->id, 'assigned_to' => $id]]);
        $sync($outside->id)->assertUnprocessable();
        $sync($inside->id)->assertCreated();
    }

    public function test_the_drawings_page_follows_the_project_rule(): void
    {
        $drawing = fn (CdeProject $project, string $status = 'wip') => \App\Models\Drawing::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cde_project_id' => $project->id, 'drawing_number' => 'D-'.uniqid(), 'title' => 'Plan', 'discipline' => 'civil', 'drawing_type' => 'plan', 'status' => $status]);
        $draft = $drawing($this->project);
        $review = $drawing($this->project, 'for_review');
        $approved = $drawing($this->project, 'approved');
        $other = $drawing($this->otherProject);
        $signIn = function (?string $role): void {
            $user = $this->external($role, 'member');
            foreach (['view_any', 'view', 'create', 'update', 'delete'] as $action) {
                $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate("{$action}_drawing", 'web'));
            }
            $this->actingAs($user->fresh());
            \App\Services\ProjectVisibility::forget();
        };
        $list = fn () => Livewire::test(DrawingPages\ListDrawings::class);
        $import = function (array $rows): array {
            $file = 'import-'.uniqid().'.csv';
            @mkdir(storage_path('app/public'), 0775, true);
            file_put_contents(storage_path('app/public/'.$file), "drawing_number,title,discipline,drawing_type,status,cde_project_id\n".implode("\n", array_map(fn ($row) => "{$row[0]},Imported,civil,plan,{$row[1]},{$row[2]}", $rows))."\n");
            $page = Livewire::test(DrawingPages\ListDrawings::class)->instance();
            (fn () => $this->processImport($file))->call($page);

            return \App\Models\Drawing::withoutGlobalScopes()->where('company_id', $this->company->id)->where('title', 'Imported')->pluck('drawing_number')->all();
        };

        // Contractor: uploads and sends for review, does not approve.
        $signIn('main_contractor');
        $list()->assertCanSeeTableRecords([$draft, $review])->assertCanNotSeeTableRecords([$other])
            ->assertTableActionVisible('edit', $draft)->assertTableActionVisible('newRevision', $draft)
            ->assertTableActionHidden('approve', $review)->assertTableActionHidden('sendBackToWip', $review)
            ->assertTableActionHidden('submitForReview', $approved)
            ->callTableAction('submitForReview', $draft);
        $this->assertSame('for_review', $draft->fresh()->status);
        $this->assertFalse(auth()->user()->can('view', $other));
        Livewire::test(DrawingPages\ViewDrawing::class, ['record' => $review->getRouteKey()])->assertActionHidden('approve')->assertActionVisible('newRevision');
        Livewire::test(DrawingPages\EditDrawing::class, ['record' => $review->getRouteKey()])->set('data.status', 'ifc')->fillForm(['title' => 'Plan 2'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Plan 2', 'for_review'], [$review->fresh()->title, $review->fresh()->status]);
        $form = ['drawing_number' => 'NEW-1', 'title' => 'New'];
        Livewire::test(DrawingPages\CreateDrawing::class)->fillForm($form + ['cde_project_id' => $this->otherProject->id])->call('create')->assertHasFormErrors(['cde_project_id']);
        Livewire::test(DrawingPages\CreateDrawing::class)->fillForm($form + ['cde_project_id' => $this->project->id])->call('create')->assertHasNoFormErrors();
        $this->assertSame('wip', \App\Models\Drawing::where('drawing_number', 'NEW-1')->value('status'));
        $this->assertSame(['I-1'], $import([['I-1', 'wip', $this->project->id], ['I-2', 'approved', $this->project->id], ['I-3', 'wip', $this->otherProject->id]]));

        // Consultant: reviews.
        $signIn('consultant');
        $list()->callTableAction('approve', $review);
        $this->assertSame('approved', $review->fresh()->status);

        // Auditor: reads.
        $signIn('auditor');
        $list()->assertCanSeeTableRecords([$draft])->assertTableActionHidden('edit', $draft)->assertTableActionHidden('newRevision', $draft)
            ->assertTableActionHidden('approve', $draft)->callTableBulkAction('delete', [$draft]);
        $this->assertNotSoftDeleted($draft);

        $this->actingAs($this->admin);
        $list()->assertCanSeeTableRecords([$draft, $other]);
    }

    public function test_site_pages_app_lists_and_the_dashboard_follow_the_project_rule(): void
    {
        $R = 'App\\Filament\\App\\Resources\\';
        $asset = \App\Models\Asset::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Crane', 'asset_tag' => uniqid(), 'status' => 'active'])->id;
        $by = $this->admin->id;
        $worker = $this->user('member')->id;
        // permission => [list page, model, data, API list, API needs]
        $kinds = [
            'daily::site::diary' => [$R.'DailySiteDiaryResource\\Pages\\ListDailySiteDiaries', \App\Models\DailySiteDiary::class, ['diary_date' => '2026-12-01', 'prepared_by' => $by], 'site-diaries', 'field_logs'],
            'safety::incident' => [$R.'SafetyIncidentResource\\Pages\\ListSafetyIncidents', \App\Models\SafetyIncident::class, ['title' => 'Slip', 'status' => 'reported', 'severity' => 'low', 'reported_by' => $by, 'incident_date' => now()], 'safety-incidents', 'safety'],
            'crew::attendance' => [$R.'CrewAttendanceResource\\Pages\\ListCrewAttendances', \App\Models\CrewAttendance::class, ['user_id' => $by, 'attendance_date' => now()->toDateString(), 'status' => 'present'], 'attendance', 'crew'],
            'equipment::allocation' => [$R.'EquipmentAllocations\\Pages\\ManageEquipmentAllocations', \App\Models\EquipmentAllocation::class, ['asset_id' => $asset, 'start_date' => '2026-12-01', 'status' => 'active'], 'equipment/allocations', 'equipment'],
            'equipment::fuel::log' => [$R.'EquipmentFuelLogs\\Pages\\ManageEquipmentFuelLogs', \App\Models\EquipmentFuelLog::class, ['asset_id' => $asset, 'log_date' => now()->toDateString(), 'liters' => 5, 'total_cost' => 70], 'equipment/fuel-logs', 'equipment'],
        ];
        $rows = [];
        foreach ($kinds as $name => [, $model, $data]) {
            $number = fn () => $name === 'safety::incident' ? ['incident_number' => 'I-'.uniqid()] : [];
            $rows[$name] = [$this->make($model, $data + $number()), $this->make($model, ['cde_project_id' => $this->otherProject->id] + ($name === 'crew::attendance' ? ['user_id' => $worker] : []) + $data + $number())];
        }
        $signIn = function (?string $role) use ($kinds): void {
            $user = $this->external($role, 'member');
            foreach ($kinds as $name => [,,,, $module]) {
                foreach (["view_any_{$name}", "view_{$name}", "update_{$name}", "delete_{$name}", "{$module}.view", "{$module}.create"] as $permission) {
                    $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
                }
            }
            $this->actingAs($user->fresh());
            \App\Services\ProjectVisibility::forget();
        };

        foreach ([null, 'auditor'] as $role) {
            $signIn($role);
            foreach ($kinds as $name => [$list]) {
                [$ours, $theirs] = $rows[$name];
                $page = Livewire::test($list)->assertCanSeeTableRecords([$ours])->assertCanNotSeeTableRecords([$theirs]);
                $role ? $page->assertTableActionHidden('edit', $ours) : $page->assertTableActionVisible('edit', $ours);
                if ($role) {
                    $page->callTableBulkAction('delete', [$ours]);
                    $this->assertNotSoftDeleted($ours);
                }
                $this->assertFalse(auth()->user()->can('view', $theirs), $name);
                $this->assertFalse(auth()->user()->can('delete', $theirs), $name);
            }
        }

        // Diaries are approved by approvers, and then only they may change them.
        $diary = $rows['daily::site::diary'][0];
        $diaries = $kinds['daily::site::diary'][0];
        $signIn('main_contractor');
        Livewire::test($diaries)->assertTableActionHidden('approve', $diary)->assertTableActionVisible('edit', $diary);
        $signIn('consultant');
        Livewire::test($diaries)->callTableAction('approve', $diary);
        $this->assertTrue($diary->fresh()->isApproved());
        $signIn('main_contractor');
        Livewire::test($diaries)->assertTableActionHidden('edit', $diary);

        // Dashboard: the same records, and no company revenue without the invoices permission.
        $signIn(null);
        $plant = (new \App\Filament\App\Widgets\ContractorOverviewWidget)->getViewData();
        $this->assertSame([1, 1], [$plant['equipment']['active'], $plant['crew']['present']]);
        $this->assertSame(CurrencyHelper::format(70, 0), $plant['equipment']['fuel_cost']);
        $overview = (new \App\Filament\App\Widgets\TenantDashboardOverview)->getViewData()['stats'];
        $this->assertSame(['active' => 1, 'total' => 1], $overview['projects']);
        $this->assertNull($overview['revenue']);
        Livewire::test(\App\Filament\App\Widgets\TenantDashboardOverview::class)->assertOk()->assertDontSee('Revenue (MTD)');
        CdeProject::withoutGlobalScopes()->whereIn('id', [$this->project->id, $this->otherProject->id])->update(['start_date' => '2026-01-01', 'end_date' => '2027-01-01']);
        $this->assertSame(['Bridge'], (new \App\Filament\App\Widgets\ProjectTimelineWidget)->getViewData()['projects']->pluck('name')->all());

        // The app.
        \Laravel\Sanctum\Sanctum::actingAs(auth()->user());
        foreach ($kinds as $name => [,,, $path]) {
            $this->getJson("/api/v1/{$path}")->assertOk()->assertJsonPath('meta.total', 1);
            if (! str_starts_with($path, 'equipment')) {
                $this->getJson("/api/v1/{$path}/{$rows[$name][0]->getRouteKey()}")->assertOk();
                $this->getJson("/api/v1/{$path}/{$rows[$name][1]->getRouteKey()}")->assertForbidden();
            }
        }
        $this->getJson('/api/v1/attendance/today')->assertOk()->assertJsonPath('data.total', 1);
        foreach ([[$this->project->id, 201], [$this->otherProject->id, 403]] as [$project, $status]) {
            $this->postJson('/api/v1/attendance', ['user_id' => $by, 'cde_project_id' => $project, 'attendance_date' => '2026-12-03', 'status' => 'present'])->assertStatus($status);
            $this->postJson('/api/v1/equipment/allocations', ['asset_id' => $asset, 'cde_project_id' => $project, 'start_date' => '2026-12-03'])->assertStatus($status);
            $this->postJson('/api/v1/equipment/fuel-logs', ['asset_id' => $asset, 'cde_project_id' => $project, 'log_date' => '2026-12-03', 'liters' => 5])->assertStatus($status);
        }

        // Signing in to the app changed the default guard; the pages use this one.
        $this->actingAs($this->admin, 'web');
        foreach ($kinds as $name => [$list]) {
            Livewire::test($list)->assertCanSeeTableRecords($rows[$name]);
        }
        Livewire::test(\App\Filament\App\Widgets\TenantDashboardOverview::class)->assertOk()->assertSee('Revenue (MTD)');
    }

    public function test_the_ai_assistant_only_draws_on_what_the_person_can_open(): void
    {
        foreach ([[$this->project, 'Ours'], [$this->otherProject, 'Theirs']] as [$project, $tag]) {
            $on = ['cde_project_id' => $project->id];
            $this->make(\App\Models\Task::class, $on + ['title' => "Task {$tag}", 'status' => 'to_do', 'priority' => 'low']);
            $this->make(\App\Models\SafetyIncident::class, $on + ['title' => "Slip {$tag}", 'status' => 'reported', 'severity' => 'low', 'incident_number' => uniqid(), 'reported_by' => $this->admin->id, 'incident_date' => now()]);
            $folder = $this->make(\App\Models\CdeFolder::class, $on + ['name' => 'Files'])->id;
            $this->make(\App\Models\CdeDocument::class, $on + ['cde_folder_id' => $folder, 'title' => "File {$tag}", 'document_number' => uniqid(), 'status' => 'published', 'uploaded_by' => $this->admin->id]);
            $boq = $this->make(\App\Models\Boq::class, $on + ['name' => 'Bill', 'boq_number' => uniqid(), 'status' => 'draft']);
            \App\Models\BoqItem::withoutGlobalScopes()->create(['boq_id' => $boq->id, 'description' => "Item {$tag}", 'quantity' => 1, 'unit' => 'm', 'unit_rate' => 5, 'amount' => 5]);
            $contract = \App\Models\Contract::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'title' => "Deal {$tag}", 'contract_number' => uniqid(), 'type' => 'service', 'status' => 'active', 'original_value' => 9]);
            $contract->projects()->attach($project->id);
        }
        \App\Models\Tender::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'title' => 'Tender secret', 'reference' => uniqid(), 'status' => 'identified']);
        $told = function ($user): string {
            $this->actingAs($user->fresh());
            \App\Services\ProjectVisibility::forget();
            $tools = new \App\Services\Ai\AssistantTools(auth()->user());
            $said = [$tools->call('list_projects', []), $tools->call('list_tenders', []), $tools->call('find_documents', ['words' => 'file'])];
            foreach (['task', 'incident'] as $kind) {
                $said[] = $tools->call('list_records', ['kind' => $kind]);
            }
            foreach ([$this->project, $this->otherProject] as $project) {
                $said[] = $tools->call('project_overview', ['project_id' => $project->id]);
                $said[] = $tools->call('contracts_and_quantities', ['project_id' => $project->id]);
            }

            return json_encode($said);
        };
        $everything = ['Task', 'Slip', 'File', 'Item', 'Deal'];

        $admin = $told($this->admin);
        $staff = $told($this->external(null, 'member'));
        foreach ($everything as $kind) {
            $this->assertStringContainsString("{$kind} Theirs", $admin);
            $this->assertStringContainsString("{$kind} Ours", $staff);
            $this->assertStringNotContainsString("{$kind} Theirs", $staff);
        }
        $this->assertStringContainsString('Tender secret', $admin);
        $this->assertStringNotContainsString('Tender secret', $staff);
        $this->assertStringNotContainsString($this->otherProject->name, $staff);

        $subcontractor = $told($this->external('subcontractor'));
        foreach (['Theirs', 'Item', 'Deal', 'budget', 'Tender secret'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $subcontractor);
        }
    }

    public function test_a_drawing_approval_covers_only_what_the_reviewer_approved(): void
    {
        $as = function (string $role) {
            $user = $this->external($role, 'member');
            foreach (['view_any_drawing', 'view_drawing', 'create_drawing', 'update_drawing', 'delete_drawing'] as $permission) {
                $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
            }
            $this->actingAs($user->fresh());
            \App\Services\ProjectVisibility::forget();

            return $user;
        };
        $drawing = $this->make(\App\Models\Drawing::class, ['drawing_number' => uniqid(), 'title' => 'Plan', 'discipline' => 'civil', 'drawing_type' => 'plan', 'status' => 'for_review']);
        $key = ['record' => $drawing->getRouteKey()];

        // The name on the approval cannot be typed in.
        $uploader = $as('main_contractor');
        Livewire::test(DrawingPages\EditDrawing::class, $key)->set('data.approved_by', $uploader->id)->set('data.approved_date', '2026-01-01')->call('save')->assertHasNoFormErrors();
        $this->assertNull($drawing->fresh()->approved_by);
        $this->assertNull($drawing->fresh()->approved_date);

        $reviewer = $as('consultant');
        Livewire::test(DrawingPages\ViewDrawing::class, $key)->callAction('approve');
        $this->assertSame($reviewer->id, $drawing->fresh()->approved_by);
        $this->assertNotNull($drawing->fresh()->approved_date);

        // Approved: an uploader cannot change or delete it, only start a revision, which needs a new review.
        foreach (['table', 'page'] as $i => $where) {
            $drawing->fresh()->update(['status' => 'ifc', 'approved_by' => $reviewer->id]);
            $as('main_contractor');
            $this->assertFalse(auth()->user()->can('update', $drawing->fresh()));
            $this->assertFalse(auth()->user()->can('delete', $drawing->fresh()));
            $where === 'table'
                ? Livewire::test(DrawingPages\ListDrawings::class)->assertTableActionHidden('edit', $drawing)->callTableAction('newRevision', $drawing, ['revision_code' => "R{$i}"])->assertHasNoTableActionErrors()
                : Livewire::test(DrawingPages\ViewDrawing::class, $key)->callAction('newRevision', ['revision_code' => "R{$i}"])->assertHasNoActionErrors();
            $now = $drawing->fresh();
            $this->assertSame(['wip', "R{$i}", null], [$now->status, $now->current_revision, $now->approved_by]);
            $this->assertSame(1, $now->revisions()->where('status', 'current')->count());
        }

        $drawing->fresh()->update(['status' => 'superseded']);
        Livewire::test(DrawingPages\ViewDrawing::class, $key)->assertActionHidden('newRevision');
    }

    public function test_every_list_can_be_sorted_by_every_column_that_offers_it(): void
    {
        $this->actingAs($this->admin);
        \Filament\Facades\Filament::setCurrentPanel('app');
        $lists = [];
        foreach (\Filament\Facades\Filament::getPanel('app')->getResources() as $resource) {
            if (isset($resource::getPages()['index'])) {
                $lists[] = [$resource::getPages()['index']->getPage(), [], [null]];
            }
        }
        $lists[] = [\App\Filament\App\Pages\ActivityLogPage::class, [], [null]];
        $tabs = [Modules\FinancialsPage::class => ['invoices', 'quotations', 'receipts', 'expenses'], Modules\SheqPage::class => ['incidents', 'inspections', 'snags', 'social', 'ncrs'],
            Modules\RfiSubmittalPage::class => ['rfis', 'submittals'], Modules\BiddingPage::class => ['tenders', 'bids']];
        foreach (glob(app_path('Filament/App/Resources/CdeProjectResource/Pages/Modules/*.php')) as $file) {
            $page = 'App\\Filament\\App\\Resources\\CdeProjectResource\\Pages\\Modules\\'.basename($file, '.php');
            if (is_subclass_of($page, \Filament\Tables\Contracts\HasTable::class)) {
                $lists[] = [$page, ['record' => $this->project->getRouteKey()], $tabs[$page] ?? [null]];
            }
        }

        $failed = [];
        $sorted = 0;
        foreach ($lists as [$page, $parameters, $pageTabs]) {
            foreach ($pageTabs as $tab) {
                $list = Livewire::test($page, $parameters);
                $tab && $list->set('activeTab', $tab);
                foreach ($list->instance()->getTable()->getColumns() as $name => $column) {
                    if ($column->isSortable()) {
                        $sorted++;
                        $query = $list->instance()->getTable()->getQuery();
                        try {
                            $column->applyRelationshipAggregates($query);
                            $column->applySort($query, 'desc');
                            $query->limit(1)->get();
                        } catch (\Throwable $e) {
                            $failed[] = class_basename($page)." {$tab} {$name}: ".substr($e->getMessage(), 0, 150);
                        }
                    }
                }
            }
        }
        $this->assertSame([], $failed);
        $this->assertGreaterThan(80, $sorted);
    }

    public function test_forms_that_fill_in_other_fields_open_and_react(): void
    {
        $this->actingAs($this->admin);
        foreach (['TenderStage', 'BidStage'] as $name) {
            Livewire::test("App\\Filament\\App\\Resources\\{$name}Resource\\Pages\\Create{$name}")->set('data.name', 'Short list')->assertSet('data.slug', 'short-list');
        }
        $diary = Livewire::test(\App\Filament\App\Resources\DailySiteDiaryResource\Pages\CreateDailySiteDiary::class);
        $diary->fillForm(['cde_project_id' => $this->project->id, 'diary_date' => '2026-12-04', 'workers_on_site' => 3])->call('create')->assertHasNoFormErrors();
        $inside = $this->external(null, 'member');
        $outside = $this->user('member');
        $this->actingAs($this->admin);
        $form = ['drawing_number' => 'P-1', 'title' => 'Plan', 'cde_project_id' => $this->project->id];
        Livewire::test(DrawingPages\CreateDrawing::class)->fillForm($form + ['drawn_by' => $outside->id])->call('create')->assertHasFormErrors(['drawn_by']);
        Livewire::test(DrawingPages\CreateDrawing::class)->fillForm($form + ['drawn_by' => $inside->id])->call('create')->assertHasNoFormErrors();
    }

    public function test_a_click_on_a_tab_shows_that_tabs_table_with_its_own_filters(): void
    {
        $this->actingAs($this->admin);
        $by = ['reported_by' => $this->admin->id];
        $incident = $this->make(\App\Models\SafetyIncident::class, $by + ['title' => 'Slip', 'incident_number' => 'I-1', 'status' => 'reported', 'severity' => 'low', 'incident_date' => now()]);
        $snag = $this->make(\App\Models\SnagItem::class, $by + ['title' => 'Crack', 'snag_number' => 'S-1', 'status' => 'open', 'severity' => 'minor', 'category' => array_key_first(\App\Models\SnagItem::$categories)]);
        $closed = $this->make(\App\Models\SnagItem::class, $by + ['title' => 'Old crack', 'snag_number' => 'S-2', 'status' => 'closed', 'severity' => 'minor', 'category' => array_key_first(\App\Models\SnagItem::$categories)]);

        $page = $this->page(Modules\SheqPage::class)->assertCanSeeTableRecords([$incident])->searchTable('Slip')
            ->set('activeTab', 'snags')->assertSee('Old crack')->assertDontSee('Slip')->assertCanSeeTableRecords([$snag, $closed])
            ->filterTable('status', ['closed'])->sortTable('snag_number')->assertCanNotSeeTableRecords([$snag])
            ->set('activeTab', 'incidents')->assertSee('Slip')->assertSet('tableSearch', 'Slip')->assertCanSeeTableRecords([$incident])
            ->set('activeTab', 'snags')->assertCanSeeTableRecords([$closed])->assertCanNotSeeTableRecords([$snag]);
        $page->resetTableFilters()->assertCanSeeTableRecords([$snag, $closed]);

        // Every tab of every page like this opens after a click, straight away.
        foreach ([Modules\SheqPage::class => ['inspections', 'social', 'ncrs', 'incidents'], Modules\RfiSubmittalPage::class => ['submittals', 'rfis'],
            Modules\BiddingPage::class => ['bids', 'tenders'], Modules\FinancialsPage::class => ['receipts', 'expenses', 'quotations', 'invoices']] as $class => $tabs) {
            $page = $this->page($class);
            foreach ($tabs as $tab) {
                $columns = array_keys($page->set('activeTab', $tab)->assertOk()->instance()->getTable()->getColumns());
                $this->assertSame(array_keys(Livewire::withQueryParams(['tab' => $tab])->test($class, ['record' => $this->project->getRouteKey()])->set('activeTab', $tab)->call('$refresh')->instance()->getTable()->getColumns()), $columns, "{$class} {$tab}");
            }
        }
    }

    public function test_a_task_file_cannot_reach_other_projects_or_people(): void
    {
        $staff = $this->taskStaff();
        $outside = $this->user('member');
        $rows = [['Good', $this->project->id, $staff->id], ['Other project', $this->otherProject->id, ''], ['Other person', $this->project->id, $outside->id], ['General', '', $outside->id]];
        $file = 'import-'.uniqid().'.csv';
        @mkdir(storage_path('app/public'), 0775, true);
        file_put_contents(storage_path('app/public/'.$file), "title,cde_project_id,assigned_to\n".implode("\n", array_map(fn ($row) => implode(',', $row), $rows))."\n");
        $page = Livewire::test(TaskPages\ListTasks::class)->instance();
        (fn () => $this->processImport($file))->call($page);
        $this->assertEqualsCanonicalizing(['Good', 'General'], Task::withoutGlobalScopes()->where('company_id', $this->company->id)->pluck('title')->all());
    }

    public function test_a_verified_ncr_is_reopened_before_it_can_be_edited(): void
    {
        $this->actingAs($this->admin);
        $ncr = $this->make(Ncr::class, ['ncr_number' => 'NCR-1', 'title' => 'x', 'reported_by' => $this->admin->id, 'type' => 'product', 'severity' => 'minor', 'status' => 'verified', 'corrective_action' => 'Fixed', 'verification_notes' => 'ok']);
        $page = $this->page(Modules\SheqPage::class)->set('activeTab', 'ncrs')->call('$refresh')
            ->assertTableActionHidden('editNcr', $ncr)
            ->callTableAction('reopenNcr', $ncr);
        $this->assertSame('corrective_action', $ncr->fresh()->status);
        $page->callTableAction('editNcr', $ncr->fresh(), ['title' => 'Changed'])->assertHasNoTableActionErrors();
        $this->assertSame('Changed', $ncr->fresh()->title);
    }

    public function test_the_api_refuses_people_and_records_of_another_company(): void
    {
        $rival = Company::create(['name' => 'Rival '.uniqid(), 'slug' => 'rival-'.uniqid(), 'is_active' => true]);
        $stranger = User::create(['name' => 'Stranger', 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $rival->id, 'user_type' => 'member', 'is_active' => true])->id;
        $theirProject = CdeProject::withoutGlobalScopes()->create(['company_id' => $rival->id, 'name' => 'Theirs', 'code' => uniqid(), 'status' => 'active'])->id;
        $theirClient = Client::withoutGlobalScopes()->create(['company_id' => $rival->id, 'name' => 'Their client'])->id;
        $theirAsset = \App\Models\Asset::withoutGlobalScopes()->create(['company_id' => $rival->id, 'name' => 'Their crane', 'asset_tag' => uniqid(), 'status' => 'active'])->id;
        $colleague = $this->external(null, 'member');
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        $url = "/api/v1/projects/{$this->project->getRouteKey()}";

        foreach ([
            ["{$url}/rfis", 'assigned_to', ['subject' => 'x', 'question' => 'x']],
            ["{$url}/submittals", 'reviewer_id', ['title' => 'x', 'type' => array_key_first(Submittal::$types)]],
            ["{$url}/tasks", 'assigned_to', ['title' => 'x']],
            ["{$url}/work-orders", 'assigned_to', ['title' => 'x']],
            ['/api/v1/attendance', 'user_id', ['cde_project_id' => $this->project->id, 'attendance_date' => '2026-12-01', 'status' => 'present']],
            ['/api/v1/projects', 'manager_id', ['name' => 'New '.uniqid()]],
        ] as [$to, $field, $data]) {
            $this->postJson($to, $data + [$field => $stranger])->assertJsonValidationErrors($field)->assertDontSee('Stranger');
            $this->postJson($to, $data + [$field => $colleague->id])->assertCreated();
        }
        $this->postJson('/api/v1/equipment/allocations', ['asset_id' => $theirAsset, 'cde_project_id' => $theirProject, 'operator_id' => $stranger, 'start_date' => '2026-12-01'])
            ->assertJsonValidationErrors(['asset_id', 'cde_project_id', 'operator_id']);
        $this->postJson('/api/v1/equipment/fuel-logs', ['asset_id' => $theirAsset, 'cde_project_id' => $theirProject, 'log_date' => '2026-12-01', 'liters' => 5])
            ->assertJsonValidationErrors(['asset_id', 'cde_project_id']);
        $this->putJson($url, ['client_id' => $theirClient, 'manager_id' => $stranger])->assertJsonValidationErrors(['client_id', 'manager_id']);

        // Someone who left stays on the records they had, but gets no new ones.
        $task = $this->make(Task::class, ['title' => 'Old', 'status' => 'todo', 'priority' => 'medium', 'assigned_to' => $colleague->id, 'created_by' => $this->admin->id]);
        $colleague->update(['is_active' => false]);
        $this->putJson("{$url}/tasks/{$task->getRouteKey()}", ['title' => 'Renamed', 'assigned_to' => $colleague->id])->assertOk();
        $this->postJson("{$url}/tasks", ['title' => 'x', 'assigned_to' => $colleague->id])->assertJsonValidationErrors('assigned_to');
    }

    public function test_print_pages_are_only_for_people_on_the_project_or_in_the_company_invoice_list(): void
    {
        $client = Client::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Payer']);
        $invoice = $this->make(Invoice::class, ['client_id' => $client->id, 'invoice_number' => 'INV-'.uniqid(), 'status' => 'sent', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'total_amount' => 100, 'created_by' => $this->admin->id]);
        $quotation = $this->make(\App\Models\Quotation::class, ['client_id' => $client->id, 'quotation_number' => 'Q-'.uniqid(), 'status' => 'sent', 'issue_date' => '2026-12-01', 'total_amount' => 100, 'created_by' => $this->admin->id]);
        $this->actingAs($this->admin);
        $payment = \App\Models\InvoicePayment::create(['invoice_id' => $invoice->id, 'amount' => 10, 'payment_date' => '2026-12-02', 'payment_method' => 'cash', 'recorded_by' => $this->admin->id]);
        $open = fn (User $user): array => array_map(function (string $url) use ($user): int {
            \App\Services\ProjectVisibility::forget();

            return $this->actingAs($user)->get($url)->status();
        }, [route('print.invoice', $invoice), route('print.receipt', $payment), route('print.quotation', $quotation)]);

        $this->assertSame([200, 200, 200], $open($this->admin));
        $this->assertSame([200, 200, 200], $open($this->external('main_contractor', 'member')), 'on the project');

        foreach (['member', 'client'] as $level) {
            $user = $this->user($level);
            $user->syncRoles([]);
            $this->assertSame([403, 403, 403], $open($user->fresh()), $level.' who is not on the project');
        }
        $accountant = $this->user('member');
        $accountant->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('view_invoice', 'web'));
        $this->assertSame([200, 200, 403], $open($accountant->fresh()), 'works from the company invoice list');
    }

    public function test_a_permission_that_was_never_set_up_is_a_refusal_not_an_error(): void
    {
        $this->assertFalse($this->user('member')->hasModulePermission('nothing.like_this'));
    }

    public function test_the_contractor_cannot_accept_its_own_submittal_or_rfi_through_the_edit_form(): void
    {
        $me = $this->external('main_contractor');
        $submittal = $this->make(Submittal::class, ['submittal_number' => 'SUB-1', 'title' => 'Steel', 'type' => array_key_first(Submittal::$types), 'status' => 'pending', 'submitted_by' => $me->id]);
        $rfi = $this->make(Rfi::class, ['rfi_number' => 'RFI-1', 'subject' => 'Q', 'question' => '?', 'priority' => 'medium', 'status' => 'open', 'raised_by' => $me->id]);

        $this->page(Modules\RfiSubmittalPage::class)->callTableAction('edit_rfi', $rfi, ['status' => 'closed'])->assertHasTableActionErrors(['status']);
        Livewire::withQueryParams(['tab' => 'submittals'])->test(Modules\RfiSubmittalPage::class, ['record' => $this->project->getRouteKey()])->callTableAction('edit_submittal', $submittal, ['status' => 'approved'])->assertHasTableActionErrors(['status']);
        $this->assertSame(['pending', 'open'], [$submittal->fresh()->status, $rfi->fresh()->status]);
    }

    public function test_a_variation_changes_the_contract_only_when_approved_by_someone_else(): void
    {
        $contract = Contract::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'contract_number' => 'C-1', 'title' => 'Main', 'type' => 'main', 'status' => 'active', 'original_value' => 1000, 'revised_value' => 1000]);
        $contract->projects()->attach($this->project->id);

        $this->external('main_contractor');
        $this->page(Modules\CostContractsPage::class)->callTableAction('addVariation', $contract, ['variation_amount' => 200, 'reason' => 'Extra pier']);
        $request = ChangeOrder::withoutGlobalScopes()->where('cde_project_id', $this->project->id)->sole();
        $this->assertSame(['submitted', 1000], [$request->status, (int) $contract->fresh()->revised_value]);
        $this->page(Modules\CostContractsPage::class)->assertSee('Extra pier')->assertActionHidden('decideVariation');

        // Even with the right to approve, not one's own request.
        $this->project->update(['standards' => ['matrix' => ['main_contractor' => ['approve_variation' => true]]]]);
        $this->page(Modules\CostContractsPage::class)->callAction('decideVariation', ['decision' => 'approved'], ['variation' => $request->id]);
        $this->assertSame(1000, (int) $contract->fresh()->revised_value);

        $this->external('client');
        $this->page(Modules\CostContractsPage::class)->callAction('decideVariation', ['decision' => 'approved'], ['variation' => $request->id])->assertHasNoActionErrors();
        $this->assertSame(['approved', 1200], [$request->fresh()->status, (int) $contract->fresh()->revised_value]);
        $this->page(Modules\CostContractsPage::class)->callAction('decideVariation', ['decision' => 'approved'], ['variation' => $request->id]);
        $this->assertSame(1200, (int) $contract->fresh()->revised_value, 'not twice');
    }
}
