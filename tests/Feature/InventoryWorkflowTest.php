<?php

namespace Tests\Feature;

use App\Filament\App\Resources\CdeProjectResource\Pages\Modules\InventoryPage;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\DeliveryNote;
use App\Models\GoodsReceivedNote;
use App\Models\MaterialIssuance;
use App\Models\MaterialRequisition;
use App\Models\Product;
use App\Models\ProjectParty;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryOperations;
use App\Services\Inventory\InventoryProblem;
use App\Support\RecordNumber;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    private User $admin;

    private User $storekeeper;

    private Product $cement;

    private Supplier $supplier;

    private Warehouse $main;

    private Warehouse $site;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Filament::setCurrentPanel('app');

        [$this->company, $this->project, $this->admin] = $this->tenant();
        $this->storekeeper = $this->person('main_contractor');
        $this->cement = Product::create(['company_id' => $this->company->id, 'name' => 'Cement', 'sku' => 'CEM', 'unit_of_measure' => 'bag', 'cost_price' => 10, 'selling_price' => 0, 'reorder_level' => 0, 'is_active' => true]);
        $this->supplier = Supplier::create(['company_id' => $this->company->id, 'name' => 'Hima', 'is_active' => true]);
        $this->main = Warehouse::create(['company_id' => $this->company->id, 'name' => 'Main store', 'is_active' => true]);
        $this->site = Warehouse::create(['company_id' => $this->company->id, 'name' => 'Site store', 'is_active' => true]);
        $this->actingAs($this->storekeeper);
    }

    private function tenant(): array
    {
        $s = uniqid();
        $company = Company::create(['name' => "Inv {$s}", 'slug' => "inv-{$s}", 'is_active' => true]);
        $company->enableModule('inventory');
        $admin = User::create(['name' => 'Admin', 'email' => "inv_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $company->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $project = CdeProject::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => "Road {$s}", 'code' => "R{$s}", 'status' => 'active']);
        $project->enableModule('inventory');

        return [$company, $project, $admin];
    }

    private function person(string $partyRole): User
    {
        $u = User::create(['name' => $partyRole, 'email' => uniqid().'@test.com', 'password' => bcrypt('x'), 'company_id' => $this->company->id, 'user_type' => 'member', 'is_active' => true]);
        $party = ProjectParty::withoutGlobalScopes()->firstOrCreate(['cde_project_id' => $this->project->id, 'role' => $partyRole], ['company_id' => $this->company->id, 'name' => $partyRole]);
        DB::table('cde_project_members')->insert(['cde_project_id' => $this->project->id, 'user_id' => $u->id, 'role' => 'member', 'project_party_id' => $party->id]);

        Permission::findOrCreate('view_any_cde::project', 'web');
        $u->givePermissionTo('view_any_cde::project');

        return $u;
    }

    private function page()
    {
        return Livewire::test(InventoryPage::class, ['record' => $this->project->getRouteKey()]);
    }

    private function stock(int $quantity, ?Warehouse $store = null): StockLevel
    {
        return StockLevel::create(['product_id' => $this->cement->id, 'warehouse_id' => ($store ?? $this->main)->id, 'quantity_on_hand' => $quantity, 'quantity_reserved' => 0, 'quantity_available' => $quantity]);
    }

    private function onHand(Warehouse $store): int
    {
        return (int) StockLevel::where('product_id', $this->cement->id)->where('warehouse_id', $store->id)->value('quantity_on_hand');
    }

    private function requisition(int $quantity = 10, string $status = 'pending', ?User $by = null): MaterialRequisition
    {
        $req = MaterialRequisition::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'requisition_number' => 'REQ-'.uniqid(), 'requester_id' => ($by ?? $this->storekeeper)->id, 'status' => $status, 'priority' => 'normal', 'purpose' => 'Slab']);
        $req->items()->create(['product_id' => $this->cement->id, 'quantity_requested' => $quantity, 'quantity_approved' => $status === 'approved' ? $quantity : null]);

        return $req;
    }

    private function po(string $status, ?User $by = null): PurchaseOrder
    {
        $po = PurchaseOrder::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'supplier_id' => $this->supplier->id, 'po_number' => 'PO-'.uniqid(), 'status' => $status, 'total_amount' => 100, 'subtotal' => 100, 'created_by' => ($by ?? $this->storekeeper)->id]);
        $po->items()->create(['product_id' => $this->cement->id, 'quantity_ordered' => 10, 'quantity_received' => 0, 'unit_price' => 10, 'total_price' => 100]);

        return $po;
    }

    // ─── Approvals ───────────────────────────────────────────

    public function test_requisitions_need_an_approver_who_is_not_the_requester(): void
    {
        $req = $this->requisition();
        $this->page()->call('approveRequisition', $req->id);
        $this->assertSame('pending', $req->fresh()->status, 'a storekeeper may not approve');

        // Give the storekeeper approval rights: still not for their own request.
        $this->project->update(['standards' => ['matrix' => ['main_contractor' => ['approve_procurement' => true]]]]);
        $this->page()->call('approveRequisition', $req->id);
        $this->assertSame('pending', $req->fresh()->status);

        $this->actingAs($this->person('main_contractor'));
        $this->page()->call('approveRequisition', $req->id);
        $this->assertSame('approved', $req->fresh()->status);
        $this->assertSame(10, (int) $req->items()->first()->quantity_approved);
    }

    public function test_a_requisition_from_another_project_cannot_be_approved_here(): void
    {
        $other = CdeProject::create(['company_id' => $this->company->id, 'name' => 'Other', 'code' => uniqid(), 'status' => 'active']);
        $req = $this->requisition();
        $req->update(['cde_project_id' => $other->id]);

        $this->actingAs($this->admin);
        $this->page()->call('approveRequisition', $req->id);
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_a_requisition_can_be_rejected_with_a_reason(): void
    {
        $req = $this->requisition();
        $this->actingAs($this->admin);
        $this->page()->callAction('rejectRequisition', ['reason' => 'Over budget'], ['id' => $req->id]);

        $this->assertSame('rejected', $req->fresh()->status);
        $this->assertSame('Over budget', $req->fresh()->rejection_reason);
    }

    public function test_a_new_purchase_order_is_always_a_draft_and_the_creator_cannot_approve_it(): void
    {
        $this->page()->call('initNewPO')
            ->set('poHeader.status', 'approved')->set('poHeader.supplier_id', $this->supplier->id)
            ->set('poItems', [['product_id' => $this->cement->id, 'description' => '', 'quantity' => 5, 'unit_price' => 10]])
            ->call('submitPO')->assertHasNoErrors();

        $po = PurchaseOrder::where('cde_project_id', $this->project->id)->sole();
        $this->assertSame('draft', $po->status);
        $this->assertEquals(50, $po->total_amount);

        $po->update(['status' => 'submitted']);
        $this->expectException(InventoryProblem::class);
        app(InventoryOperations::class)->decidePurchaseOrder($this->project, $po->id, $this->storekeeper, true);
    }

    public function test_an_approved_purchase_order_can_no_longer_be_edited(): void
    {
        $po = $this->po('approved');
        $this->page()->call('editPO', $po->id)->set('poItems.0.unit_price', 999)->call('submitPO');
        $this->assertEquals(100, $po->fresh()->total_amount);
    }

    public function test_clients_and_auditors_cannot_change_stock(): void
    {
        $this->stock(20);
        foreach (['client', 'auditor', 'consultant'] as $role) {
            $this->actingAs($this->person($role));
            $this->page()->assertForbidden(); // stock is not theirs to see
        }
        // A site team that may look, but not change.
        $this->project->update(['standards' => ['matrix' => ['consultant' => ['see_stock' => true]]]]);
        foreach (['consultant'] as $role) {
            $this->actingAs($this->person($role));
            $this->page()->set('adjustmentForm', ['warehouse_id' => $this->main->id, 'product_id' => $this->cement->id, 'type' => 'count', 'new_quantity' => 1, 'reason' => 'x', 'notes' => ''])
                ->call('submitAdjustment');
        }
        $this->assertSame(20, $this->onHand($this->main));
        $this->assertSame(0, StockAdjustment::count());
    }

    // ─── Stock movements ─────────────────────────────────────

    public function test_receiving_goods_adds_stock_and_closes_the_order(): void
    {
        $po = $this->po('ordered');
        $this->page()->call('initNewGRN', $po->id)->set('grnHeader.warehouse_id', $this->main->id)
            ->set('grnItems.0.qty_received', 6)->set('grnItems.0.qty_rejected', 2)
            ->call('submitGRN')->assertHasNoErrors();
        $this->assertSame(4, $this->onHand($this->main));
        $this->assertSame('partially_received', $po->fresh()->status);
        $this->assertSame('partial', GoodsReceivedNote::where('purchase_order_id', $po->id)->value('status'));

        $this->page()->call('initNewGRN', $po->id)->set('grnHeader.warehouse_id', $this->main->id)->call('submitGRN');
        $this->assertSame(10, $this->onHand($this->main));
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_goods_cannot_be_received_against_an_unapproved_order(): void
    {
        $po = $this->po('draft');
        $this->page()->call('initNewGRN', $po->id)->set('grnHeader.warehouse_id', $this->main->id)->call('submitGRN');
        $this->assertSame(0, $this->onHand($this->main));
        $this->assertSame(0, GoodsReceivedNote::where('purchase_order_id', $po->id)->count());
    }

    public function test_issuing_takes_goods_off_the_shelf_and_a_shortage_changes_nothing(): void
    {
        $this->stock(8);
        $req = $this->requisition(10, 'approved');
        $issue = fn (int $q) => $this->page()->call('promptIssueRequisition', $req->id)
            ->set('issuanceForm.warehouse_id', $this->main->id)->set('issuanceForm.quantity', $q)->call('submitIssuance');

        $issue(9);
        $this->assertSame(8, $this->onHand($this->main));
        $this->assertSame(0, MaterialIssuance::where('material_requisition_id', $req->id)->count());
        $this->assertSame('approved', $req->fresh()->status);

        $issue(5);
        $level = StockLevel::where('warehouse_id', $this->main->id)->sole();
        $this->assertSame([3, 0, 3], [(int) $level->quantity_on_hand, (int) $level->quantity_reserved, (int) $level->quantity_available]);
        $this->assertSame('partially_issued', $req->fresh()->status);
        $this->assertSame('issued', MaterialIssuance::where('material_requisition_id', $req->id)->value('status'));
    }

    public function test_a_transfer_leaves_one_store_and_arrives_in_the_other_once(): void
    {
        $this->stock(10);
        $this->page()->call('initNewTransfer')
            ->set('transferHeader.from_warehouse_id', $this->main->id)->set('transferHeader.to_warehouse_id', $this->site->id)
            ->set('transferItems', [['product_id' => $this->cement->id, 'quantity' => 4]])
            ->call('submitTransfer')->assertHasNoErrors();
        $this->assertSame([6, 0], [$this->onHand($this->main), $this->onHand($this->site)]);

        $dn = DeliveryNote::where('cde_project_id', $this->project->id)->sole();
        $this->page()->call('markDNDelivered', $dn->id);
        $this->page()->call('markDNDelivered', $dn->id);
        $this->assertSame([6, 4], [$this->onHand($this->main), $this->onHand($this->site)]);
        $this->assertSame('received', StockTransfer::where('cde_project_id', $this->project->id)->sole()->status);
    }

    public function test_a_transfer_larger_than_the_stock_saves_nothing(): void
    {
        $this->stock(3);
        $this->page()->call('initNewTransfer')
            ->set('transferHeader.from_warehouse_id', $this->main->id)->set('transferHeader.to_warehouse_id', $this->site->id)
            ->set('transferItems', [['product_id' => $this->cement->id, 'quantity' => 4]])->call('submitTransfer');
        $this->assertSame(3, $this->onHand($this->main));
        $this->assertSame(0, StockTransfer::where('cde_project_id', $this->project->id)->count());
    }

    public function test_another_companys_store_is_refused(): void
    {
        [$otherCompany] = $this->tenant();
        $foreign = Warehouse::withoutGlobalScopes()->create(['company_id' => $otherCompany->id, 'name' => 'Theirs', 'is_active' => true]);
        $this->page()->set('adjustmentForm', ['warehouse_id' => $foreign->id, 'product_id' => $this->cement->id, 'type' => 'count', 'new_quantity' => 1, 'reason' => 'x', 'notes' => ''])
            ->call('submitAdjustment')->assertHasErrors('adjustmentForm.warehouse_id');
        $this->assertSame(0, StockLevel::withoutGlobalScopes()->where('warehouse_id', $foreign->id)->count());
    }

    // ─── Numbers ─────────────────────────────────────────────

    public function test_numbers_do_not_repeat_after_a_delete_and_each_company_has_its_own(): void
    {
        $next = fn (int $company) => DB::transaction(fn () => RecordNumber::next(GoodsReceivedNote::class, 'grn_number', 'GRN-', $company));
        $make = fn (Company $c, CdeProject $p) => GoodsReceivedNote::withoutGlobalScopes()->create(['company_id' => $c->id, 'cde_project_id' => $p->id, 'grn_number' => $next($c->id), 'status' => 'accepted', 'received_date' => now()]);

        $make($this->company, $this->project);
        $second = $make($this->company, $this->project);
        $second->delete();
        $this->assertSame('GRN-00003', $next($this->company->id));

        [$otherCompany, $otherProject] = $this->tenant();
        $this->assertSame('GRN-00001', $make($otherCompany, $otherProject)->grn_number);
    }

    // ─── One-time correction ─────────────────────────────────

    public function test_reconcile_previews_first_then_corrects_old_issues(): void
    {
        $level = $this->stock(10);
        $level->update(['quantity_reserved' => 4, 'quantity_available' => 6]);
        $issue = MaterialIssuance::create(['company_id' => $this->company->id, 'cde_project_id' => $this->project->id, 'issuance_number' => 'ISS-1', 'warehouse_id' => $this->main->id, 'status' => 'issued', 'issue_date' => now(), 'purpose' => 'site_use', 'created_by' => $this->admin->id]);
        $issue->items()->create(['product_id' => $this->cement->id, 'quantity_issued' => 4]);

        $this->artisan('inventory:reconcile-issued', ['--company' => $this->company->id])->assertSuccessful();
        $this->assertSame(10, $this->onHand($this->main));
        $this->artisan('inventory:reconcile-issued', ['--company' => $this->company->id, '--apply' => true])->assertSuccessful();
        $this->assertSame([6, 0, 6], [$this->onHand($this->main), (int) $level->fresh()->quantity_reserved, (int) $level->fresh()->quantity_available]);
    }

    public function test_every_inventory_tab_opens_for_staff_and_for_someone_who_may_only_look(): void
    {
        $this->stock(5);
        $this->requisition();
        $this->po('submitted');
        $this->project->update(['standards' => ['matrix' => ['supervisor' => ['see_stock' => true]]]]);
        foreach ([$this->storekeeper, $this->admin, $this->person('supervisor')] as $user) {
            $this->actingAs($user);
            foreach (['products', 'stores', 'stock_monitor', 'assets', 'requisitions', 'purchase_orders', 'grn', 'issuances', 'delivery_notes', 'transfers', 'tracking', 'adjustments', 'inv_reports', 'audit_trail'] as $tab) {
                $this->page()->set('activeInventoryTab', $tab)->assertOk();
            }
        }
    }

    /** Filament only adds its dialogs with its own table; this tab has none. */
    public function test_dialogs_can_open_on_a_tab_without_a_filament_table(): void
    {
        $this->requisition();
        $this->actingAs($this->admin);
        $this->page()->set('activeInventoryTab', 'requisitions')
            ->assertSeeHtml('wire:partial="action-modals"')->assertSee('Waiting for approval')->assertSee('Reject');
    }

    public function test_whoever_edited_or_submitted_an_order_cannot_approve_it(): void
    {
        $this->project->update(['standards' => ['matrix' => ['main_contractor' => ['approve_procurement' => true]]]]);
        $po = $this->po('draft');
        $editor = $this->person('main_contractor');
        $this->actingAs($editor);
        $this->page()->call('editPO', $po->id)->set('poItems.0.unit_price', 20)->call('submitPO')->assertHasNoErrors();
        // A second person edits afterwards; the first editor is still remembered.
        $this->actingAs($this->person('main_contractor'));
        $this->page()->call('editPO', $po->id)->call('submitPO')->assertHasNoErrors();
        $po->refresh()->update(['status' => 'submitted']);
        $this->assertCount(3, $po->preparedBy());
        try {
            app(InventoryOperations::class)->decidePurchaseOrder($this->project, $po->id, $editor, true);
            $this->fail('the editor approved their own changes');
        } catch (InventoryProblem) {
        }
        $approved = app(InventoryOperations::class)->decidePurchaseOrder($this->project, $po->id, $this->person('main_contractor'), true);
        $this->assertSame('approved', $approved->status);
    }

    public function test_goods_are_not_issued_to_another_companys_user(): void
    {
        [, , $stranger] = $this->tenant();
        $this->stock(8);
        $req = $this->requisition(5, 'approved');
        $this->page()->call('promptIssueRequisition', $req->id)->set('issuanceForm.warehouse_id', $this->main->id)
            ->set('issuanceForm.issued_to', $stranger->id)->set('issuanceForm.quantity', 1)
            ->call('submitIssuance')->assertHasErrors('issuanceForm.issued_to');
        $this->assertSame(8, $this->onHand($this->main));
    }
}
