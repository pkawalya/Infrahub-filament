<?php

namespace Tests\Feature;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CrewAttendance;
use App\Models\DailySiteDiary;
use App\Models\MaterialRequisition;
use App\Models\Product;
use App\Models\ProjectParty;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** The endpoints behind the phone app and the /mobile pages. */
class FieldApiTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $admin;

    private CdeProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filament.default_filesystem_disk'));
        $this->company = $this->company();
        $this->admin = $this->person('company_admin');
        $this->project = $this->projectIn($this->company, ['budget' => 1000, 'end_date' => today()->addDays(30)]);
    }

    private function company(): Company
    {
        $s = uniqid();

        return Company::create(['name' => "Field {$s}", 'slug' => "field-{$s}", 'is_active' => true]);
    }

    private function person(string $type, ?Company $company = null): User
    {
        return User::create(['name' => 'P'.uniqid(), 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => ($company ?? $this->company)->id, 'user_type' => $type, 'is_active' => true]);
    }

    private function projectIn(Company $company, array $with = []): CdeProject
    {
        return CdeProject::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Dam '.uniqid(), 'code' => uniqid(), 'status' => 'active', ...$with]);
    }

    private function task(array $with = []): Task
    {
        return Task::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'title' => 'Pour slab', 'status' => 'to_do', 'priority' => 'high', ...$with]);
    }

    public function test_home_and_project_show_real_figures(): void
    {
        $this->task(['status' => 'done']);
        $this->task(['progress_percent' => 50, 'status' => 'in_progress', 'assigned_to' => $this->admin->id, 'due_date' => today()->subDay()]);
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/field/home')->assertOk()
            ->assertJsonPath('data.projects.0.progress', 75)->assertJsonPath('data.projects.0.days_left', 30)
            ->assertJsonPath('data.my_open_tasks', 1)->assertJsonPath('data.alerts.0.kind', 'tasks')->assertJsonPath('data.projects.0.status_label', 'Behind')
            ->assertJsonPath('data.user.company', $this->company->name);
        $this->getJson("/api/v1/field/projects/{$this->project->id}")->assertOk()
            ->assertJsonPath('data.budget.percent', 0)->assertJsonPath('data.tasks.overdue', 1);
    }

    public function test_another_company_and_people_without_rights_are_kept_out(): void
    {
        $other = $this->projectIn($this->company());
        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/field/projects/{$other->id}")->assertNotFound();
        $this->getJson("/api/v1/field/attendance?project_id={$other->id}")->assertNotFound();
        $this->postJson('/api/v1/field/reports', ['project_id' => $other->id, 'date' => today()->toDateString(), 'notes' => 'x'])->assertNotFound();

        foreach (['projects.view', 'tasks.view', 'inventory.view', 'crew.view'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $member = $this->person('member');
        Sanctum::actingAs($member);
        $this->getJson('/api/v1/field/home')->assertOk()->assertJsonPath('data.can.materials', false)->assertJsonCount(0, 'data.projects');
        $this->getJson('/api/v1/field/materials')->assertForbidden();

        // May use the modules, but is not on the project, and sees no costs.
        $member->givePermissionTo(['projects.view', 'inventory.view', 'crew.view']);
        Product::create(['company_id' => $this->company->id, 'name' => 'Cement', 'sku' => uniqid(), 'cost_price' => 10, 'is_active' => true]);
        $this->getJson("/api/v1/field/projects/{$this->project->id}")->assertNotFound();
        $this->getJson('/api/v1/field/materials')->assertForbidden();

        // On the project for the company: stock without costs. For the client or as an outsider: no stock.
        $place = fn (User $user, string $role) => DB::table('cde_project_members')->updateOrInsert(['cde_project_id' => $this->project->id, 'user_id' => $user->id], [
            'role' => 'member', 'created_at' => now(), 'updated_at' => now(),
            'project_party_id' => ProjectParty::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'name' => $role.uniqid(), 'role' => $role])->id,
        ]);
        $place($member, 'main_contractor');
        $this->getJson('/api/v1/field/materials')->assertOk()->assertJsonPath('data.total_value', null)->assertJsonPath('data.items.0.unit_cost', null);
        $place($member, 'client');
        $this->getJson('/api/v1/field/materials')->assertForbidden();
        $this->getJson('/api/v1/field/home')->assertJsonPath('data.can.materials', false);
    }

    public function test_tasks_filter_and_progress_is_saved(): void
    {
        $task = $this->task();
        $this->task(['title' => 'Old', 'status' => 'done']);
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/field/tasks?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Pour slab');
        $this->postJson("/api/v1/field/tasks/{$task->id}/progress", ['progress' => 40])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->assertSame(40, (int) $task->fresh()->progress_percent);
        $this->postJson("/api/v1/field/tasks/{$task->id}/progress", ['progress' => 100])->assertJsonPath('data.status', 'done');

        // The older endpoint used to drop the progress without saying so.
        $this->patchJson("/api/v1/projects/{$this->project->getRouteKey()}/tasks/{$task->getRouteKey()}/progress", ['progress' => 60])->assertOk();
        $this->assertSame([60, 'in_progress'], [(int) $task->fresh()->progress_percent, $task->fresh()->status]);
        $this->postJson("/api/v1/projects/{$this->project->getRouteKey()}/tasks", ['title' => 'New', 'progress' => 10])->assertCreated()
            ->assertJsonPath('data.status', 'to_do')->assertJsonPath('data.progress_percent', 10);
    }

    public function test_clocking_in_and_out_keeps_one_record_a_day(): void
    {
        $worker = $this->person('company_admin'); // on every project
        Sanctum::actingAs($this->admin);
        $send = fn (string $way, string $time) => $this->postJson('/api/v1/field/attendance/clock', ['project_id' => $this->project->id, 'user_id' => $worker->id, 'direction' => $way, 'date' => today()->toDateString(), 'time' => $time]);

        $send('out', '17:00')->assertStatus(422);
        // Phones send forms, where every value is text; the answer must still carry a number.
        $this->post('/api/v1/field/attendance/clock', ['project_id' => (string) $this->project->id, 'user_id' => (string) $worker->id, 'direction' => 'in', 'date' => today()->toDateString(), 'time' => '07:30'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.id', $worker->id)->assertJsonPath('data.clock_in', '07:30');
        $send('in', '09:00')->assertJsonPath('data.clock_in', '07:30');
        $send('out', '16:00')->assertJsonPath('data.clock_out', '16:00');
        $send('out', '18:00')->assertJsonPath('data.clock_out', '16:00'); // the first one stands
        $this->assertSame(8.5, (float) CrewAttendance::where('user_id', $worker->id)->sole()->hours_worked);

        $list = $this->getJson("/api/v1/field/attendance?project_id={$this->project->id}")->assertOk()->assertJsonPath('data.present', 1)->assertJsonPath('data.absent', 1)->assertJsonPath('data.rate', 50);
        $this->assertCount(2, $list->json('data.people'));

        // Only someone who may change attendance turns a recorded absence into a presence, and no one an approved day.
        $clerk = $this->person('member');
        Permission::findOrCreate('crew.create', 'web');
        $clerk->givePermissionTo('crew.create');
        $this->project->update(['manager_id' => $clerk->id]);
        $record = CrewAttendance::where('user_id', $worker->id)->sole();
        $record->update(['clock_in' => null, 'clock_out' => null, 'status' => 'absent']);
        Sanctum::actingAs($clerk->fresh());
        $send('in', '08:00')->assertStatus(422);
        Sanctum::actingAs($this->admin);
        $record->update(['approved_by' => $this->admin->id]);
        $send('in', '08:00')->assertStatus(422);
        $this->assertNull($record->fresh()->clock_in);
        $this->postJson('/api/v1/field/attendance/clock', ['project_id' => $this->project->id, 'user_id' => $worker->id, 'direction' => 'in', 'date' => today()->subDays(20)->toDateString(), 'time' => '08:00'])->assertStatus(422);

        $stranger = $this->person('member');
        $this->postJson('/api/v1/field/attendance/clock', ['project_id' => $this->project->id, 'user_id' => $stranger->id, 'direction' => 'in', 'date' => today()->toDateString(), 'time' => '08:00'])->assertStatus(422);
    }

    public function test_a_report_with_photos_is_saved_once_and_later_ones_add_to_it(): void
    {
        Sanctum::actingAs($this->admin);
        $send = fn (string $key, string $notes) => $this->withHeaders(['X-Idempotency-Key' => $key, 'Accept' => 'application/json'])->post('/api/v1/field/reports', [
            'project_id' => $this->project->id, 'date' => today()->toDateString(), 'notes' => $notes, 'issue' => 'Rain', 'photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))],
        ]);
        $send('k1', 'Morning')->assertCreated()->assertJsonCount(1, 'data.photos');
        $send('k1', 'Morning')->assertCreated()->assertHeader('X-Idempotency-Replayed', 'true');
        $links = $send('k2', 'Afternoon')->assertCreated()->assertJsonCount(2, 'data.photos')->json('data.photos');
        $this->get($links[1])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(str_replace('/photos/', '/photos/1', $links[1]))->assertForbidden();
        $this->travel(8)->days();
        $this->get($links[1])->assertForbidden();
        $this->travelBack();
        $report = DailySiteDiary::where('cde_project_id', $this->project->id)->sole();
        $report->update(['photos' => array_reverse($report->photos)]);
        $this->get($links[1])->assertNotFound(); // the link was for the other photo
        $report->update(['photos' => array_reverse($report->photos)]);
        $this->get($links[1])->assertOk();

        $this->assertSame("Morning\n\nAfternoon", $report->work_performed);
        $disk = Storage::disk(config('filament.default_filesystem_disk'));
        foreach ($report->photos as $path) {
            $this->assertStringStartsWith("companies/{$this->company->id}/site-diary-photos/", $path);
            $disk->assertExists($path);
        }

        $report->update(['approved_by' => $this->admin->id, 'approved_at' => now()]);
        $send('k3', 'Late')->assertStatus(422);
        $this->withHeaders(['X-Idempotency-Key' => 'k4', 'Accept' => 'application/json'])->post('/api/v1/field/reports', ['project_id' => $this->project->id, 'date' => today()->toDateString(), 'notes' => 'x', 'photos' => [UploadedFile::fake()->create('a.php', 5)]])->assertStatus(422);

        $report->delete();
        $this->get($links[1])->assertNotFound();
    }

    public function test_materials_and_requisitions(): void
    {
        $product = Product::create(['company_id' => $this->company->id, 'name' => 'Cement', 'sku' => uniqid(), 'cost_price' => 10, 'reorder_level' => 5, 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/field/materials')->assertOk()->assertJsonPath('data.total_items', 1)->assertJsonPath('data.items.0.low', true);

        $body = ['project_id' => $this->project->id, 'product_id' => $product->id, 'quantity' => 50, 'purpose' => 'Slab'];
        $this->withHeaders(['X-Idempotency-Key' => 'r1'])->postJson('/api/v1/field/requisitions', $body)->assertCreated();
        $this->withHeaders(['X-Idempotency-Key' => 'r1'])->postJson('/api/v1/field/requisitions', $body)->assertCreated();
        $requisition = MaterialRequisition::where('cde_project_id', $this->project->id)->sole();
        $this->assertSame(50, (int) $requisition->items()->sole()->quantity_requested);

        $foreign = Product::withoutGlobalScopes()->create(['company_id' => $this->company()->id, 'name' => 'X', 'sku' => uniqid(), 'is_active' => true]);
        $this->withHeaders(['X-Idempotency-Key' => 'r2'])->postJson('/api/v1/field/requisitions', [...$body, 'product_id' => $foreign->id])->assertStatus(422);
    }

    public function test_the_older_diary_and_attendance_endpoints_keep_every_field(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/site-diaries', ['cde_project_id' => $this->project->id, 'diary_date' => today()->toDateString(), 'workforce_own' => 12, 'issues_delays' => 'Rain'])
            ->assertCreated()->assertJsonPath('data.workers_on_site', 12)->assertJsonPath('data.delays', 'Rain');
        $this->postJson('/api/v1/attendance', ['user_id' => $this->admin->id, 'cde_project_id' => $this->project->id, 'attendance_date' => today()->toDateString(), 'status' => 'present', 'check_in' => '07:15'])
            ->assertCreated()->assertJsonPath('data.clock_in', '07:15');
    }
}
