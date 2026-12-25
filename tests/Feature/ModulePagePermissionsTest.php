<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\Modules;
use App\Models\Boq;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\DailySiteLog;
use App\Models\Expense;
use App\Models\ProjectParty;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ModulePagePermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private const TABS = [
        Modules\BiddingPage::class => [null], Modules\BoqPage::class => [null], Modules\CdePage::class => [null],
        Modules\CoreFsmPage::class => [null], Modules\CostContractsPage::class => [null], Modules\EquipmentPage::class => [null],
        Modules\FieldManagementPage::class => [null], Modules\PlanningProgressPage::class => [null], Modules\SubcontractorPage::class => [null],
        Modules\SuggestionBoxPage::class => [null], Modules\TaskWorkflowPage::class => [null],
        Modules\FinancialsPage::class => ['invoices', 'receipts', 'expenses', 'quotations'],
        Modules\RfiSubmittalPage::class => ['rfis', 'submittals'],
        Modules\SheqPage::class => ['incidents', 'inspections', 'snags', 'social', 'ncrs'],
    ];

    private Company $company;

    private CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('app');
        $s = uniqid();
        $this->company = Company::create(['name' => "Perm {$s}", 'slug' => "perm-{$s}", 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Bridge', 'code' => $s, 'status' => 'active']);
        foreach (array_keys(\App\Models\Module::$availableModules) as $module) {
            $this->company->enableModule($module);
            $this->project->enableModule($module);
        }
    }

    private function person(string $role): User
    {
        $u = User::create(['name' => $role, 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $party = ProjectParty::withoutGlobalScopes()->firstOrCreate(['cde_project_id' => $this->project->id, 'role' => $role], ['company_id' => $this->company->id, 'name' => $role]);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $u->id, 'role' => 'member', 'project_party_id' => $party->id]);
        Permission::findOrCreate('view_any_cde::project', 'web');
        $u->givePermissionTo('view_any_cde::project');
        $this->actingAs($u);

        return $u;
    }

    private function page(string $class, ?string $tab = null)
    {
        $page = Livewire::test($class, ['record' => $this->project->getRouteKey()]);

        return $tab ? $page->set('activeTab', $tab)->call('$refresh') : $page;
    }

    /** @return array<string> names of the buttons this person is allowed to use */
    private function allowed(string $class, ?string $tab = null): array
    {
        if (! $class::canAccess(['record' => $this->project])) {
            $this->page($class)->assertForbidden();

            return [];
        }
        $page = $this->page($class, $tab)->instance();
        $page->bootedInteractsWithTable();
        $header = (fn () => $this->cachedHeaderActions)->call($page);
        $actions = collect($header)->flatMap(fn ($a) => $a instanceof ActionGroup ? array_values($a->getFlatActions()) : [$a]);
        if ($page instanceof HasTable) {
            $actions = $actions->concat($page->getTable()->getFlatActions())->concat($page->getTable()->getFlatBulkActions());
        }

        return $actions->filter(fn ($a) => $a->isAuthorized())->map(fn ($a) => $a->getName())->unique()->values()->all();
    }

    public function test_an_auditor_is_offered_no_button_that_changes_anything(): void
    {
        // With the finances open, as for a funder, so every page but the company's own is checked.
        $this->project->update(['standards' => ['matrix' => ['auditor' => array_fill_keys(\App\Services\ProjectResponsibilityMatrix::AUDITOR_SEES, true)]]]);
        $this->person('auditor');
        foreach (self::TABS as $class => $tabs) {
            foreach ($tabs as $tab) {
                $writes = array_filter($this->allowed($class, $tab), fn ($n) => ! preg_match('/^(view|print|export|open|back|workflow_approve)/i', $n));
                $this->assertSame([], array_values($writes), class_basename($class)." {$tab}");
            }
        }
    }

    public function test_every_module_page_with_a_table_is_covered_here(): void
    {
        $pages = collect(glob(app_path('Filament/App/Resources/CdeProjectResource/Pages/Modules/*.php')))
            ->map(fn ($f) => 'App\\Filament\\App\\Resources\\CdeProjectResource\\Pages\\Modules\\'.basename($f, '.php'))
            ->filter(fn ($c) => is_subclass_of($c, HasTable::class))
            ->reject(fn ($c) => $c === Modules\InventoryPage::class); // InventoryWorkflowTest
        $this->assertEqualsCanonicalizing(array_keys(self::TABS), $pages->values()->all(), 'Add the new page to TABS.');
    }

    public function test_the_contractor_keeps_daily_work_but_not_approvals(): void
    {
        $this->person('main_contractor');
        $boq = $this->allowed(Modules\BoqPage::class);
        $this->assertContains('createBoq', $boq);
        $this->assertContains('edit', $boq);
        $this->assertNotContains('approve', $boq);
        $this->assertContains('createLog', $log = $this->allowed(Modules\FieldManagementPage::class));
        $this->assertNotContains('approve', $log);
        $this->assertContains('createWorkOrder', $this->allowed(Modules\CoreFsmPage::class));
        $this->assertNotContains('approve', $this->allowed(Modules\FinancialsPage::class, 'expenses'));
    }

    public function test_a_subcontractor_records_work_but_not_prices(): void
    {
        $this->person('subcontractor');
        $this->assertContains('createLog', $this->allowed(Modules\FieldManagementPage::class));
        $this->assertSame([], $this->allowed(Modules\BoqPage::class));
        $this->assertSame([], $this->allowed(Modules\FinancialsPage::class, 'invoices'));
    }

    public function test_site_logs_are_approved_by_the_supervisor_and_then_fixed(): void
    {
        $contractor = $this->person('main_contractor');
        $log = DailySiteLog::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'log_date' => '2026-12-01', 'status' => 'submitted', 'created_by' => $contractor->id]);
        $this->page(Modules\FieldManagementPage::class)->assertTableActionHidden('approve', $log)
            ->callTableAction('edit', $log, ['status' => 'approved']);
        $this->assertSame('submitted', $log->fresh()->status);

        $this->person('supervisor');
        $this->page(Modules\FieldManagementPage::class)->callTableAction('approve', $log);
        $this->assertSame('approved', $log->fresh()->status);

        $this->actingAs($contractor);
        $this->page(Modules\FieldManagementPage::class)->assertTableActionHidden('edit', $log)->assertTableActionHidden('delete', $log);
    }

    public function test_an_approved_boq_or_expense_is_no_longer_changed_by_the_contractor(): void
    {
        $user = $this->person('main_contractor');
        $boq = Boq::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'boq_number' => 'B-1', 'name' => 'Main', 'status' => 'draft', 'created_by' => $user->id]);
        $page = $this->page(Modules\BoqPage::class)->assertTableActionVisible('edit', $boq);
        $page->callTableAction('updateStatus', $boq, ['status' => 'approved'])->assertHasTableActionErrors(['status']);
        $boq->update(['status' => 'approved']);
        $this->page(Modules\BoqPage::class)->assertTableActionHidden('edit', $boq)->assertTableActionHidden('delete', $boq)->assertTableActionVisible('viewDetail', $boq);

        $draft = Boq::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'boq_number' => 'B-2', 'name' => 'Second', 'status' => 'draft', 'created_by' => $user->id]);
        $this->page(Modules\BoqPage::class)->callTableBulkAction('bulkStatus', [$boq, $draft], ['status' => 'submitted']);
        $this->assertSame(['approved', 'submitted'], [$boq->fresh()->status, $draft->fresh()->status]);

        $expense = Expense::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'title' => 'Fuel', 'amount' => 10, 'category' => 'materials', 'expense_date' => '2026-12-01', 'status' => 'pending', 'recorded_by' => $user->id]);
        $this->page(Modules\FinancialsPage::class, 'expenses')->assertTableActionHidden('approve', $expense)->assertTableActionVisible('edit', $expense);
        $expense->update(['status' => 'approved']);
        $this->page(Modules\FinancialsPage::class, 'expenses')->assertTableActionHidden('edit', $expense);
    }

    public function test_the_schedule_ignores_read_only_people_and_forged_fields(): void
    {
        $task = Task::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'title' => 'Dig', 'status' => 'to_do', 'priority' => 'medium']);
        $this->person('client');
        $this->page(Modules\TaskWorkflowPage::class)->assertDontSee('New Task')
            ->call('updateTaskField', $task->id, 'title', 'Changed')
            ->set('newTask', ['title' => 'X', 'start_date' => '2026-12-01', 'type' => 'task'])->call('submitNewTask');
        $this->assertSame(1, Task::where('cde_project_id', $this->project->id)->count());
        $this->assertSame('Dig', $task->fresh()->title);

        $this->person('main_contractor');
        $other = Company::create(['name' => 'O', 'slug' => uniqid(), 'is_active' => true]);
        $this->page(Modules\TaskWorkflowPage::class)->assertSee('New Task')->call('openEditTaskModal', $task->id)
            ->set('editTask.title', 'Dig deep')->set('editTask.company_id', $other->id)->call('submitEditTask')->assertHasNoErrors();
        $fresh = Task::withoutGlobalScopes()->find($task->id);
        $this->assertSame(['Dig deep', $this->company->id], [$fresh->title, (int) $fresh->company_id]);
    }

    public function test_an_import_only_reads_a_file_that_was_uploaded(): void
    {
        $this->person('main_contractor');
        $victim = storage_path('app/import-guard-'.uniqid().'.xml');
        file_put_contents($victim, '<Project/>');
        try {
            foreach (['importMsp.msp_file' => 'submitImportMsp', 'importExcel.xlsx_file' => 'submitImportExcel'] as $field => $method) {
                $this->page(Modules\TaskWorkflowPage::class)->set($field, basename($victim))->call($method);
                $this->assertFileExists($victim);
            }
        } finally {
            @unlink($victim);
        }

        Task::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'title' => 'Keep me', 'status' => 'to_do', 'priority' => 'medium']);
        $xml = '<?xml version="1.0"?><Project xmlns="http://schemas.microsoft.com/project"><Tasks><Task><UID>1</UID><ID>1</ID><Name>Imported</Name><Start>2026-12-01T08:00:00</Start><Finish>2026-12-02T17:00:00</Finish><Duration>PT16H0M0S</Duration><OutlineLevel>1</OutlineLevel></Task></Tasks></Project>';
        $this->page(Modules\TaskWorkflowPage::class)
            ->call('openImportMspModal')->set('importMsp.clear_existing', true)
            ->set('importMsp.msp_file', \Illuminate\Http\UploadedFile::fake()->createWithContent('plan.xml', $xml))->call('submitImportMsp');
        $this->assertSame(1, Task::where('cde_project_id', $this->project->id)->where('title', 'Imported')->count());
        $this->assertSame(1, Task::where('cde_project_id', $this->project->id)->where('title', 'Keep me')->count(), 'only the project manager may replace the plan');
    }
}
