<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\TaskWorkflowPage;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Services\MsProjectService;
use App\Services\ProjectResponsibilityMatrix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class TaskAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    /** @var array<string, User> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $s = uniqid();
        $this->company = Company::create(['name' => "Tasks {$s}", 'slug' => "tasks-{$s}", 'is_active' => true, 'max_users' => 50, 'max_projects' => 50, 'billing_cycle' => 'unlimited']);
        foreach (['admin' => 'company_admin', 'foreman' => 'member', 'stranger' => 'member'] as $who => $level) {
            $this->p[$who] = User::create(['name' => ucfirst($who).' Okello', 'email' => "{$who}_{$s}@test.com", 'password' => 'x', 'company_id' => $this->company->id, 'user_type' => $level, 'is_active' => true]);
        }
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Bridge', 'code' => "B{$s}", 'status' => 'active', 'manager_id' => $this->p['admin']->id]);
        foreach (array_keys(\App\Models\Module::$availableModules) as $module) {
            $this->company->enableModule($module);
            $this->project->enableModule($module);
        }
        \Spatie\Permission\Models\Permission::findOrCreate('view_any_cde::project', 'web');
        collect($this->p)->each->givePermissionTo('view_any_cde::project');
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $this->p['foreman']->id, 'role' => 'member']);
        ProjectResponsibilityMatrix::forget();
        DB::table('notifications')->whereIn('notifiable_id', collect($this->p)->pluck('id'))->delete();
        $this->actingAs($this->p['admin']);
        Filament::setCurrentPanel('app');
    }

    private function task(string $title, array $more = []): Task
    {
        return Task::create($more + ['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'title' => $title, 'status' => 'to_do', 'priority' => 'medium']);
    }

    public function test_many_tasks_are_given_away_at_once_with_one_message(): void
    {
        $tasks = collect([$this->task('Dig'), $this->task('Pour <b>slab</b>'), $this->task('Phase 1', ['is_summary' => true])]);

        $page = Livewire::test(TaskWorkflowPage::class, ['record' => $this->project->getRouteKey()]);
        $this->assertStringContainsString('2 without a person', $page->instance()->getStats()[0]['sub']);
        $page->filterTable('unassigned')->assertCanSeeTableRecords($tasks->take(2))->assertCanNotSeeTableRecords($tasks->slice(2))->resetTableFilters()
            ->callTableBulkAction('bulkAssign', $tasks, ['assigned_to' => $this->p['foreman']->id]);

        $this->assertSame([$this->p['foreman']->id, $this->p['foreman']->id, null], $tasks->map(fn ($t) => $t->fresh()->assigned_to)->all());
        $told = $this->p['foreman']->notifications()->get();
        $this->assertCount(1, $told);
        $this->assertStringContainsString('2 tasks assigned to you', $told[0]->data['title']);
        $this->assertStringNotContainsString('<b>', $told[0]->data['body'], 'typed text is not HTML under the bell');
    }

    public function test_table_filters_work(): void
    {
        $page = Livewire::test(TaskWorkflowPage::class, ['record' => $this->project->getRouteKey()]);
        foreach (['milestones', 'summary', 'overdue', 'has_baseline'] as $filter) {
            $page->filterTable($filter)->assertOk()->resetTableFilters();
        }

        // Filament hands the query to a parameter with exactly this name; any other gets null.
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $this->assertDoesNotMatchRegularExpression('/(->query\(|\b(true|false|blank): )fn \(\$(?!query\b)\w+\)/', file_get_contents($file->getPathname()), $file->getPathname());
        }
    }

    public function test_only_people_on_the_project_can_be_chosen(): void
    {
        $task = $this->task('Dig');
        Livewire::test(TaskWorkflowPage::class, ['record' => $this->project->getRouteKey()])
            ->callTableBulkAction('bulkAssign', [$task], ['assigned_to' => $this->p['stranger']->id]);
        $this->assertNull($task->fresh()->assigned_to);
    }

    public function test_a_new_task_defaults_to_the_person_making_it_unless_they_run_the_project(): void
    {
        $page = fn () => Livewire::test(TaskWorkflowPage::class, ['record' => $this->project->getRouteKey()])->call('openTaskModal')->get('newTask.assigned_to');
        $this->assertNull($page());
        $this->actingAs($this->p['foreman']);
        ProjectResponsibilityMatrix::forget();
        $this->assertSame($this->p['foreman']->id, $page());
    }

    public function test_an_imported_schedule_gives_tasks_to_the_people_it_names(): void
    {
        $task = fn (int $uid, string $name, string $names = '') => "<Task><UID>{$uid}</UID><ID>{$uid}</ID><Name>{$name}</Name><OutlineLevel>1</OutlineLevel><Start>2030-01-01T08:00:00</Start><Finish>2030-01-05T17:00:00</Finish><Duration>PT40H0M0S</Duration><ResourceNames>{$names}</ResourceNames></Task>";
        $xml = '<?xml version="1.0"?><Project><Name>P</Name><Tasks>'.$task(1, 'By email').$task(2, 'By name', 'foreman  okello[50%],Crane').$task(3, 'Stranger', 'Stranger Okello').'</Tasks>'
            .'<Resources><Resource><UID>7</UID><Name>F. O.</Name><Type>1</Type><EmailAddress>'.strtoupper($this->p['foreman']->email).'</EmailAddress></Resource></Resources>'
            .'<Assignments><Assignment><TaskUID>1</TaskUID><ResourceUID>7</ResourceUID></Assignment></Assignments></Project>';

        $result = app(MsProjectService::class)->import($xml, $this->project->id, $this->company->id);

        $this->assertSame(2, $result['tasks_assigned']);
        $assigned = Task::where('cde_project_id', $this->project->id)->pluck('assigned_to', 'title');
        $this->assertSame($this->p['foreman']->id, $assigned['By email']);
        $this->assertSame($this->p['foreman']->id, $assigned['By name']);
        $this->assertNull($assigned['Stranger']);
        $this->assertCount(1, $this->p['foreman']->notifications()->get());
    }
}
