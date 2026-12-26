<?php

namespace Tests\Feature;

use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\BoqVarianceAlert;
use App\Models\CdeProject;
use App\Models\ChangeOrder;
use App\Models\Company;
use App\Models\Contract;
use App\Models\PaymentCertificate;
use App\Models\ProjectParty;
use App\Models\User;
use App\Services\ProjectResponsibilityMatrix;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CommercialApiTest extends TestCase
{
    use DatabaseTransactions;

    private Company $companyA;

    private Company $companyB;

    private User $adminA;

    private User $adminB;

    private CdeProject $projectA1;

    private CdeProject $projectA2;

    private CdeProject $projectB1;

    private Contract $contractA;

    private Boq $boqA1;

    private Boq $boqA2;

    private Boq $boqB1;

    private ChangeOrder $changeOrderA1;

    private ChangeOrder $changeOrderA2;

    private ChangeOrder $changeOrderB1;

    private PaymentCertificate $certA1;

    private PaymentCertificate $certA2;

    private PaymentCertificate $certB1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        ProjectResponsibilityMatrix::forget();

        $s = uniqid();

        $this->companyA = Company::create([
            'name' => "Commercial A {$s}",
            'code' => "CMA{$s}",
            'status' => 'active',
            'is_active' => true,
        ]);
        $this->companyB = Company::create([
            'name' => "Commercial B {$s}",
            'code' => "CMB{$s}",
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->adminA = User::create([
            'name' => 'Admin A',
            'email' => "comm_admin_a_{$s}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->companyA->id,
            'user_type' => 'company_admin',
            'is_active' => true,
        ]);
        $this->adminB = User::create([
            'name' => 'Admin B',
            'email' => "comm_admin_b_{$s}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->companyB->id,
            'user_type' => 'company_admin',
            'is_active' => true,
        ]);

        $this->projectA1 = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => 'Highway Phase 1',
            'code' => "HW1-{$s}",
            'status' => 'active',
        ]);
        $this->projectA2 = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'name' => 'Highway Phase 2',
            'code' => "HW2-{$s}",
            'status' => 'active',
        ]);
        $this->projectB1 = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'name' => 'Tenant B Bridge',
            'code' => "TBB-{$s}",
            'status' => 'active',
        ]);

        $this->contractA = Contract::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'contract_number' => "CTR-A-{$s}",
            'title' => 'Main Civil Works Contract',
            'status' => 'active',
            'original_value' => 1000000,
            'revised_value' => 1050000,
            'created_by' => $this->adminA->id,
        ]);

        $contractB = Contract::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'contract_number' => "CTR-B-{$s}",
            'title' => 'Tenant B Contract',
            'status' => 'active',
            'original_value' => 500000,
            'revised_value' => 500000,
            'created_by' => $this->adminB->id,
        ]);

        // BOQs
        $this->boqA1 = Boq::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA1->id,
            'contract_id' => $this->contractA->id,
            'boq_number' => "BOQ-A1-{$s}",
            'name' => 'Earthworks & Pavement BOQ',
            'status' => 'approved',
            'total_value' => 15000,
            'currency' => 'USD',
            'created_by' => $this->adminA->id,
        ]);

        $itemOver = BoqItem::withoutGlobalScopes()->create([
            'boq_id' => $this->boqA1->id,
            'item_code' => 'EW-01',
            'description' => 'Excavation works',
            'unit' => 'm3',
            'quantity' => 100,
            'unit_rate' => 100,
            'amount' => 10000,
            'actual_quantity' => 120,
            'actual_cost' => 12000,
            'variance_amount' => 2000,
            'variance_percent' => 20.00,
            'category' => 'labor',
            'sort_order' => 1,
        ]);

        BoqItem::withoutGlobalScopes()->create([
            'boq_id' => $this->boqA1->id,
            'item_code' => 'EW-02',
            'description' => 'Compaction',
            'unit' => 'm2',
            'quantity' => 100,
            'unit_rate' => 50,
            'amount' => 5000,
            'actual_quantity' => 90,
            'actual_cost' => 4500,
            'variance_amount' => -500,
            'variance_percent' => -10.00,
            'category' => 'equipment',
            'sort_order' => 2,
        ]);

        BoqVarianceAlert::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'boq_id' => $this->boqA1->id,
            'boq_item_id' => $itemOver->id,
            'cde_project_id' => $this->projectA1->id,
            'severity' => 'high',
            'alert_type' => 'overrun',
            'title' => '[HIGH] Cost Overrun: Excavation works',
            'message' => 'Excavation works exceeded budget by 20%.',
            'budgeted_value' => 10000,
            'actual_value' => 12000,
            'variance_percent' => 20.00,
            'is_acknowledged' => false,
        ]);

        $this->boqA2 = Boq::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA2->id,
            'boq_number' => "BOQ-A2-{$s}",
            'name' => 'Phase 2 BOQ',
            'status' => 'draft',
            'total_value' => 5000,
            'created_by' => $this->adminA->id,
        ]);

        $this->boqB1 = Boq::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB1->id,
            'boq_number' => "BOQ-B1-{$s}",
            'name' => 'Tenant B Secret BOQ',
            'status' => 'approved',
            'total_value' => 99999,
            'created_by' => $this->adminB->id,
        ]);

        // Change Orders
        $this->changeOrderA1 = ChangeOrder::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA1->id,
            'contract_id' => $this->contractA->id,
            'co_number' => "CO-A1-{$s}",
            'title' => 'Additional Drainage Culvert',
            'status' => 'submitted',
            'amount' => 25000,
            'time_extension_days' => 10,
            'requested_by' => $this->adminA->id,
        ]);
        $this->changeOrderA2 = ChangeOrder::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA2->id,
            'contract_id' => $this->contractA->id,
            'co_number' => "CO-A2-{$s}",
            'title' => 'Phase 2 Variation',
            'status' => 'approved',
            'amount' => 12000,
            'requested_by' => $this->adminA->id,
        ]);
        $this->changeOrderB1 = ChangeOrder::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB1->id,
            'contract_id' => $contractB->id,
            'co_number' => "CO-B1-{$s}",
            'title' => 'Tenant B Secret Variation',
            'status' => 'approved',
            'amount' => 88888,
            'requested_by' => $this->adminB->id,
        ]);

        // Payment Certificates
        $this->certA1 = PaymentCertificate::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA1->id,
            'contract_id' => $this->contractA->id,
            'certificate_number' => "IPC-A1-{$s}",
            'type' => 'interim',
            'status' => 'certified',
            'period_from' => '2026-01-01',
            'period_to' => '2026-01-31',
            'gross_value_to_date' => 200000,
            'previous_certified' => 100000,
            'this_certificate_gross' => 100000,
            'net_payable' => 95000,
            'vat_amount' => 17100,
            'total_payable' => 112100,
            'prepared_by' => $this->adminA->id,
        ]);
        $this->certA2 = PaymentCertificate::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA2->id,
            'contract_id' => $this->contractA->id,
            'certificate_number' => "IPC-A2-{$s}",
            'type' => 'interim',
            'status' => 'submitted',
            'period_from' => '2026-02-01',
            'period_to' => '2026-02-28',
            'gross_value_to_date' => 50000,
            'net_payable' => 45000,
            'total_payable' => 45000,
            'prepared_by' => $this->adminA->id,
        ]);
        $this->certB1 = PaymentCertificate::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'cde_project_id' => $this->projectB1->id,
            'contract_id' => $contractB->id,
            'certificate_number' => "IPC-B1-{$s}",
            'type' => 'final',
            'status' => 'paid',
            'period_from' => '2026-01-01',
            'period_to' => '2026-01-31',
            'gross_value_to_date' => 500000,
            'net_payable' => 500000,
            'total_payable' => 500000,
            'prepared_by' => $this->adminB->id,
        ]);
    }

    public function test_admin_can_list_and_show_boqs_with_items_and_variance_summary(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $listResponse = $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs");

        $listResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->boqA1->id)
            ->assertJsonPath('data.0.items_count', 2);

        $showResponse = $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs/{$this->boqA1->getRouteKey()}");

        $showResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $this->boqA1->id)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.variance_summary.budgeted_total', 15000)
            ->assertJsonPath('data.variance_summary.actual_total', 16500)
            ->assertJsonPath('data.variance_summary.variance_amount', 1500)
            ->assertJsonPath('data.variance_summary.variance_percent', 10)
            ->assertJsonPath('data.variance_summary.items_count', 2)
            ->assertJsonPath('data.variance_summary.items_over_budget', 1)
            ->assertJsonPath('data.variance_summary.items_under_budget', 1)
            ->assertJsonPath('data.variance_summary.unacknowledged_alerts', 1);
    }

    public function test_admin_can_list_and_show_change_orders(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->changeOrderA1->id);

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders/{$this->changeOrderA1->getRouteKey()}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $this->changeOrderA1->id)
            ->assertJsonPath('data.title', 'Additional Drainage Culvert');
    }

    public function test_admin_can_list_and_show_payment_certificates(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $this->certA1->id);

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates/{$this->certA1->getRouteKey()}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $this->certA1->id)
            ->assertJsonPath('data.type', 'interim');
    }

    public function test_cross_project_show_returns_404(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs/{$this->boqA2->getRouteKey()}")
            ->assertNotFound();

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders/{$this->changeOrderA2->getRouteKey()}")
            ->assertNotFound();

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates/{$this->certA2->getRouteKey()}")
            ->assertNotFound();
    }

    public function test_cross_tenant_access_is_refused(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        // Company A admin targeting Company B's project
        $this->getJson("/api/v1/projects/{$this->projectB1->getRouteKey()}/boqs")
            ->assertStatus(404);
        $this->getJson("/api/v1/projects/{$this->projectB1->getRouteKey()}/change-orders")
            ->assertStatus(404);
        $this->getJson("/api/v1/projects/{$this->projectB1->getRouteKey()}/payment-certificates")
            ->assertStatus(404);

        // Company A admin targeting own project with Company B's record IDs
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs/{$this->boqB1->getRouteKey()}")
            ->assertNotFound();
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders/{$this->changeOrderB1->getRouteKey()}")
            ->assertNotFound();
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates/{$this->certB1->getRouteKey()}")
            ->assertNotFound();
    }

    public function test_subcontractor_party_without_commercial_visibility_is_denied(): void
    {
        $subcontractor = $this->makePartyMember('subcontractor', ['boq.view', 'financials.view']);
        $this->actingAs($subcontractor, 'sanctum');

        // Subcontractor has neither see_boq nor see_contracts
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs")
            ->assertForbidden();
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs/{$this->boqA1->getRouteKey()}")
            ->assertForbidden();

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders")
            ->assertForbidden();
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders/{$this->changeOrderA1->getRouteKey()}")
            ->assertForbidden();

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates")
            ->assertForbidden();
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates/{$this->certA1->getRouteKey()}")
            ->assertForbidden();
    }

    public function test_client_party_can_view_contracts_but_not_boq(): void
    {
        $clientMember = $this->makePartyMember('client', ['boq.view', 'financials.view']);
        $this->actingAs($clientMember, 'sanctum');

        // Client defaults include see_contracts, NOT see_boq
        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs")
            ->assertForbidden();

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_consultant_party_can_view_all_commercial_endpoints(): void
    {
        $consultant = $this->makePartyMember('consultant', ['boq.view', 'financials.view']);
        $this->actingAs($consultant, 'sanctum');

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/boqs")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/change-orders")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/projects/{$this->projectA1->getRouteKey()}/payment-certificates")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    private function makePartyMember(string $partyRole, array $permissions): User
    {
        $s = uniqid();
        $user = User::create([
            'name' => ucfirst($partyRole).' User',
            'email' => "comm_{$partyRole}_{$s}@test.com",
            'password' => bcrypt('secret'),
            'company_id' => $this->companyA->id,
            'user_type' => 'member',
            'is_active' => true,
        ]);

        foreach ($permissions as $perm) {
            Permission::findOrCreate($perm, 'web');
            $user->givePermissionTo($perm);
        }

        $party = ProjectParty::withoutGlobalScopes()->create([
            'company_id' => $this->companyA->id,
            'cde_project_id' => $this->projectA1->id,
            'name' => ucfirst($partyRole)." Org {$s}",
            'role' => $partyRole,
        ]);

        DB::table('cde_project_members')->insert([
            'cde_project_id' => $this->projectA1->id,
            'user_id' => $user->id,
            'role' => 'member',
            'project_party_id' => $party->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ProjectResponsibilityMatrix::forget();

        return $user->fresh();
    }
}
