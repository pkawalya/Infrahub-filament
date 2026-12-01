<?php

namespace Tests\Feature;

use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\InheritsCompanyFromParent;
use App\Models\User;
use App\Services\CompanyBackup\TenantDataMap;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * GUARDRAIL — every model holding company data must be tenant-scoped.
 *
 * If this fails after adding a model or table:
 *  - table has company_id       → add `use BelongsToCompany;` to the model;
 *  - child table (FK to company data) → add a company_id column (backfilled
 *    from the parent) plus BelongsToCompany + InheritsCompanyFromParent;
 *  - genuinely global/platform  → add it to EXEMPT below with a reason.
 */
class TenantScopeCoverageTest extends TestCase
{
    use DatabaseTransactions;

    /** Model => why it is not company-scoped. */
    protected const EXEMPT = [
        'User' => 'identity: login/auth must resolve users before a tenant is known; scoped explicitly in resources',
        'Role' => 'spatie roles: global roles (company_id null) must stay visible to every company',
        'Roles' => 'alias of the spatie roles table (see Role)',
        'Company' => 'the tenant itself',
        'Setting' => 'per-user and platform-wide settings, keyed by user_id',
        'Subscription' => 'platform plans',
        'Module' => 'platform module catalogue',
        'BlockedIp' => 'platform security',
        'Appointment' => 'public demo-booking form, before a company exists',
        'Notification' => 'per-user notifications (notifiable morph)',
        // Legacy ticket tracker / old document system — not loaded by any panel (Phase 3 removes them).
        'Project' => 'legacy', 'Epic' => 'legacy', 'Ticket' => 'legacy', 'TicketComment' => 'legacy',
        'TicketHistory' => 'legacy', 'TicketPriority' => 'legacy', 'TicketStatus' => 'legacy',
        'ProjectNote' => 'legacy', 'ProjectDocument' => 'legacy', 'ProjectFolder' => 'legacy',
        'DocumentVersion' => 'legacy', 'DocumentHistory' => 'legacy', 'ExternalAccess' => 'legacy',
    ];

    /** @return array<string, class-string<Model>> */
    protected function models(): array
    {
        $models = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $reflection = new \ReflectionClass($class);
            if (! $reflection->isAbstract() && $reflection->isSubclassOf(Model::class)) {
                $models[basename($file, '.php')] = $class;
            }
        }

        return $models;
    }

    public function test_every_model_with_company_data_is_scoped(): void
    {
        $ownedTables = app(TenantDataMap::class)->tables();
        $problems = [];

        foreach ($this->models() as $name => $class) {
            if (isset(self::EXEMPT[$name])) {
                continue;
            }

            $table = (new $class)->getTable();
            if (! Schema::hasTable($table)) {
                continue;
            }

            $scoped = in_array(BelongsToCompany::class, class_uses_recursive($class), true);

            if (Schema::hasColumn($table, 'company_id')) {
                if (! $scoped) {
                    $problems[] = "{$name}: table `{$table}` has company_id but the model does not use BelongsToCompany";
                }
            } elseif (isset($ownedTables[$table]) || $this->referencesCompanyData($table)) {
                $problems[] = "{$name}: `{$table}` holds company data but has no company_id column";
            }
        }

        $this->assertSame([], $problems, "Unscoped company data:\n- ".implode("\n- ", $problems));
    }

    public function test_scoped_child_models_declare_their_parent(): void
    {
        foreach ($this->models() as $name => $class) {
            if (! in_array(InheritsCompanyFromParent::class, class_uses_recursive($class), true)) {
                continue;
            }

            $parents = (new \ReflectionProperty($class, 'companyParents'))->getValue();
            $this->assertNotEmpty($parents, "{$name} must list its parent relation(s) in \$companyParents");
            foreach ($parents as $relation) {
                $this->assertTrue(method_exists($class, $relation), "{$name}::{$relation}() does not exist");
            }
        }
    }

    public function test_child_rows_inherit_company_and_cannot_be_attached_to_another_company(): void
    {
        [$companyA, $userA, $boqA] = $this->companyWithBoq('A');
        [$companyB, $userB, $boqB] = $this->companyWithBoq('B');

        // Created with no logged-in user (queue/console): company comes from the parent.
        $item = BoqItem::create(['boq_id' => $boqA->id, 'item_code' => '1', 'description' => 'Rebar', 'unit' => 't', 'quantity' => 1, 'unit_rate' => 1, 'amount' => 1]);
        $this->assertSame($companyA->id, (int) $item->company_id);

        // Company B cannot see it, even by id.
        $this->actingAs($userB);
        $this->assertNull(BoqItem::find($item->id));
        $this->assertSame(0, BoqItem::where('boq_id', $boqA->id)->count());

        // …nor attach a new line to A's BOQ with a forged id.
        $this->expectException(AuthorizationException::class);
        BoqItem::create(['boq_id' => $boqA->id, 'item_code' => '2', 'description' => 'Forged', 'unit' => 't', 'quantity' => 1, 'unit_rate' => 1, 'amount' => 1]);
    }

    public function test_child_rows_cannot_be_moved_to_another_companys_parent(): void
    {
        [, $userA, $boqA] = $this->companyWithBoq('A');
        [, , $boqB] = $this->companyWithBoq('B');

        $this->actingAs($userA);
        $item = BoqItem::create(['boq_id' => $boqA->id, 'item_code' => '1', 'description' => 'Rebar', 'unit' => 't', 'quantity' => 1, 'unit_rate' => 1, 'amount' => 1]);

        $this->expectException(AuthorizationException::class);
        $item->update(['boq_id' => $boqB->id]);
    }

    public function test_child_rows_cannot_reference_another_companys_records(): void
    {
        [, $userA, $boqA] = $this->companyWithBoq('A');
        [$companyB] = $this->companyWithBoq('B');
        $productB = \DB::table('products')->insertGetId(['company_id' => $companyB->id, 'name' => 'B cement', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($userA);

        // Own BOQ, but a forged product id from company B.
        $this->expectException(AuthorizationException::class);
        BoqItem::create(['boq_id' => $boqA->id, 'product_id' => $productB, 'item_code' => '1', 'description' => 'x', 'unit' => 't', 'quantity' => 1, 'unit_rate' => 1, 'amount' => 1]);
    }

    public function test_backfill_fills_legacy_child_rows_from_their_parents(): void
    {
        [$companyA, , $boqA] = $this->companyWithBoq('A');

        $item = BoqItem::create(['boq_id' => $boqA->id, 'item_code' => '1', 'description' => 'Rebar', 'unit' => 't', 'quantity' => 1, 'unit_rate' => 1, 'amount' => 1]);
        $usageId = \DB::table('boq_material_usages')->insertGetId(['boq_item_id' => $item->id, 'quantity_used' => 1, 'usage_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        // Simulate rows written before the column existed (two levels deep).
        \DB::table('boq_items')->where('id', $item->id)->update(['company_id' => null]);

        $migration = require database_path('migrations/2026_12_02_100000_add_company_id_to_child_tables.php');
        $migration->backfill();

        $this->assertSame($companyA->id, (int) \DB::table('boq_items')->where('id', $item->id)->value('company_id'));
        $this->assertSame($companyA->id, (int) \DB::table('boq_material_usages')->where('id', $usageId)->value('company_id'));
    }

    /** Does the table have a foreign key into a table that carries company_id? */
    protected function referencesCompanyData(string $table): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if ($fk['foreign_table'] !== 'users' && $fk['foreign_table'] !== $table
                && Schema::hasColumn($fk['foreign_table'], 'company_id')) {
                return true;
            }
        }

        return false;
    }

    protected function companyWithBoq(string $label): array
    {
        $s = uniqid();
        $company = Company::create(['name' => "Scope {$label} {$s}", 'code' => "SC{$label}{$s}", 'status' => 'active']);
        $user = User::create(['name' => "User {$label}", 'email' => "scope_{$label}_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $project = CdeProject::create(['name' => "P {$s}", 'code' => "P{$s}", 'company_id' => $company->id, 'status' => 'active', 'created_by' => $user->id]);
        $boq = Boq::create(['company_id' => $company->id, 'cde_project_id' => $project->id, 'name' => "BOQ {$label}", 'boq_number' => "B{$label}{$s}"]);

        return [$company, $user, $boq];
    }
}
