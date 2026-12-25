<?php

namespace Tests\Feature;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\SafetyIncident;
use App\Models\SnagItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** What an offline device may and may not write through the generic sync route. */
class OfflineSyncGuardTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $s = uniqid();
        $this->company = Company::create(['name' => "Sync {$s}", 'slug' => "sync-{$s}", 'is_active' => true]);
        $this->project = CdeProject::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Dam', 'code' => $s, 'status' => 'active']);
        $this->worker = $this->user($this->company, 'member');
    }

    private function user(Company $company, string $type): User
    {
        return User::create(['name' => 'U', 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => $type, 'is_active' => true]);
    }

    private function sync(string $resource, array $data, ?int $id = null)
    {
        return $this->postJson('/api/v1/offline-sync/generic', ['resource' => $resource, 'action' => $id ? 'update' : 'create', 'record_id' => $id, 'data' => $data]);
    }

    public function test_field_staff_can_sync_each_resource_they_have_permission_for(): void
    {
        foreach (['tasks', 'work_orders', 'field_logs', 'crew', 'safety', 'quality'] as $group) {
            Permission::findOrCreate("{$group}.create", 'web');
        }
        $pid = $this->project->id;
        $this->join('member');
        $payloads = [
            'tasks' => ['tasks', ['cde_project_id' => $pid, 'title' => 'Pour slab']],
            'work-orders' => ['work_orders', ['cde_project_id' => $pid, 'title' => 'Fix pump']],
            'daily-site-diaries' => ['field_logs', ['cde_project_id' => $pid, 'diary_date' => '2026-12-01']],
            'crew-attendances' => ['crew', ['user_id' => $this->worker->id, 'cde_project_id' => $pid, 'attendance_date' => '2026-12-01', 'status' => 'present']],
            'safety-incidents' => ['safety', ['cde_project_id' => $pid, 'title' => 'Slip']],
            'snag-items' => ['quality', ['cde_project_id' => $pid, 'title' => 'Crack']],
        ];
        foreach ($payloads as $resource => [$group, $data]) {
            Sanctum::actingAs($this->worker->fresh());
            $this->sync($resource, $data)->assertForbidden();
            $this->worker->givePermissionTo("{$group}.create");
            Sanctum::actingAs($this->worker->fresh());
            $response = $this->sync($resource, $data);
            $this->assertSame(201, $response->status(), $resource.': '.$response->getContent());
        }
    }

    public function test_sign_off_fields_are_ignored(): void
    {
        Sanctum::actingAs($admin = $this->user($this->company, 'company_admin'));

        $id = $this->sync('snag-items', ['cde_project_id' => $this->project->id, 'title' => 'Crack', 'verified_by' => $admin->id, 'verified_at' => now()->toDateTimeString(), 'resolved_at' => now()->toDateTimeString()])->assertCreated()->json('id');
        $snag = SnagItem::withoutGlobalScopes()->find($id);
        $this->assertNull($snag->verified_by);
        $this->assertNull($snag->verified_at);
        $this->assertNull($snag->resolved_at);
        $this->sync('snag-items', ['status' => 'closed'], $id)->assertUnprocessable();

        $id = $this->sync('safety-incidents', ['title' => 'Slip', 'cde_project_id' => $this->project->id, 'investigated_by' => $admin->id, 'ptw_status' => 'approved', 'ptw_issuer_id' => $admin->id])->assertCreated()->json('id');
        $incident = SafetyIncident::withoutGlobalScopes()->find($id);
        $this->assertNull($incident->investigated_by);
        $this->assertNull($incident->ptw_issuer_id);
        $this->assertNotSame('approved', $incident->ptw_status);
    }

    public function test_an_update_does_not_change_who_reported_the_record(): void
    {
        $snag = SnagItem::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'snag_number' => 'S-1', 'title' => 'Crack', 'status' => 'open', 'reported_by' => $this->worker->id]);
        Sanctum::actingAs($this->user($this->company, 'company_admin'));
        $this->sync('snag-items', ['title' => 'Wide crack', 'reported_by' => 1], $snag->id)->assertOk();
        $this->assertSame(['Wide crack', $this->worker->id], [$snag->fresh()->title, (int) $snag->fresh()->reported_by]);
    }

    public function test_links_to_another_company_are_refused(): void
    {
        $other = Company::create(['name' => 'Other', 'slug' => uniqid(), 'is_active' => true]);
        $theirProject = CdeProject::withoutGlobalScopes()->create(['company_id' => $other->id, 'name' => 'X', 'code' => uniqid(), 'status' => 'active']);
        $theirUser = $this->user($other, 'member');
        Sanctum::actingAs($this->user($this->company, 'company_admin'));

        $this->sync('tasks', ['title' => 'T', 'cde_project_id' => $theirProject->id])->assertUnprocessable();
        $this->sync('tasks', ['title' => 'T', 'assigned_to' => $theirUser->id])->assertUnprocessable();
        $this->postJson('/api/v1/offline-sync/site-diaries', ['cde_project_id' => $theirProject->id, 'diary_date' => '2026-12-01'])->assertUnprocessable();
        $this->postJson('/api/v1/offline-sync/attendance', ['user_id' => $theirUser->id, 'attendance_date' => '2026-12-01', 'status' => 'present'])->assertUnprocessable();
    }

    private function join(string $role): void
    {
        \Illuminate\Support\Facades\DB::table('cde_project_members')->updateOrInsert(['cde_project_id' => $this->project->id, 'user_id' => $this->worker->id], ['role' => $role]);
    }

    public function test_the_dedicated_routes_need_the_same_permissions(): void
    {
        $routes = [
            'site-diaries' => ['field_logs', ['cde_project_id' => $this->project->id, 'diary_date' => '2026-12-01']],
            'attendance' => ['crew', ['cde_project_id' => $this->project->id, 'user_id' => $this->worker->id, 'attendance_date' => '2026-12-01', 'status' => 'present']],
            'safety-incidents' => ['safety', ['cde_project_id' => $this->project->id, 'title' => 'Slip']],
        ];
        foreach ($routes as $route => [$group, $data]) {
            Permission::findOrCreate("{$group}.create", 'web');
            $this->join('member');
            Sanctum::actingAs($this->worker->fresh());
            $this->postJson("/api/v1/offline-sync/{$route}", $data)->assertForbidden();

            $this->worker->givePermissionTo("{$group}.create");
            $this->join('viewer'); // read-only on this project
            Sanctum::actingAs($this->worker->fresh());
            $this->postJson("/api/v1/offline-sync/{$route}", $data)->assertForbidden();

            $this->join('member');
            $this->postJson("/api/v1/offline-sync/{$route}", $data)->assertCreated();
        }
    }
}
