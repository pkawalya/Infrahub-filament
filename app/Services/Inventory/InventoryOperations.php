<?php

namespace App\Services\Inventory;

use App\Models\CdeProject;
use App\Models\DeliveryNote;
use App\Models\GoodsReceivedNote;
use App\Models\MaterialIssuance;
use App\Models\MaterialRequisition;
use App\Models\ProductTracking;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\RecordNumber;
use Illuminate\Support\Facades\DB;

/**
 * Each inventory step, saved completely or not at all.
 *
 * Throws InventoryProblem with a message for the user when a step cannot go
 * ahead. Who may do what is decided by the caller (capabilities manage_stock
 * and approve_procurement), except that nobody approves their own request.
 */
class InventoryOperations
{
    public function __construct(private StockLedger $stock) {}

    // ─── Approvals ───────────────────────────────────────────

    /** Company admins may approve their own request, so a small company is never stuck. */
    public static function mayDecide(User $user, ?int ...$involved): bool
    {
        return ! in_array((int) $user->id, array_map('intval', $involved), true) || $user->isSuperAdmin() || $user->canManageCompany();
    }

    public function decideRequisition(CdeProject $project, int $id, User $by, bool $approve, ?string $reason = null): MaterialRequisition
    {
        return DB::transaction(function () use ($project, $id, $by, $approve, $reason) {
            $req = MaterialRequisition::where('cde_project_id', $project->id)->lockForUpdate()->find($id);

            if (! $req || $req->status !== 'pending') {
                throw new InventoryProblem('This requisition is no longer waiting for approval.');
            }
            if (! self::mayDecide($by, $req->requester_id)) {
                throw new InventoryProblem('Someone else needs to approve your own requisition.');
            }

            if ($approve) {
                $req->items->each(fn ($item) => $item->update(['quantity_approved' => $item->quantity_requested]));
                $req->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
            } else {
                $req->update(['status' => 'rejected', 'rejection_reason' => $reason]);
            }

            return $req;
        });
    }

    public function decidePurchaseOrder(CdeProject $project, int $id, User $by, bool $approve, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($project, $id, $by, $approve, $reason) {
            $po = PurchaseOrder::where('cde_project_id', $project->id)->lockForUpdate()->find($id);

            if (! $po || ! $po->canBeApproved()) {
                throw new InventoryProblem('This purchase order is no longer waiting for approval.');
            }
            if (! self::mayDecide($by, ...$po->preparedBy())) {
                throw new InventoryProblem('You prepared this purchase order, so someone else needs to approve it.');
            }

            $po->update($approve
                ? ['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]
                : ['status' => 'rejected', 'rejection_reason' => $reason, 'approved_by' => null, 'approved_at' => null]);

            return $po;
        });
    }

    // ─── Receiving ───────────────────────────────────────────

    /**
     * @param  array{purchase_order_id: ?int, warehouse_id: int, received_date: ?string, delivery_note_ref: ?string, notes: ?string}  $header
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function receiveGoods(CdeProject $project, User $by, array $header, array $lines): GoodsReceivedNote
    {
        return DB::transaction(function () use ($project, $by, $header, $lines) {
            $po = null;
            if ($header['purchase_order_id']) {
                $po = PurchaseOrder::where('cde_project_id', $project->id)->lockForUpdate()->find($header['purchase_order_id']);
                if (! $po || ! in_array($po->status, ['approved', 'ordered', 'partially_received'], true)) {
                    throw new InventoryProblem('Goods can only be received against an approved purchase order.');
                }
            }

            $lines = array_values(array_filter($lines, fn ($l) => (int) ($l['qty_received'] ?? 0) > 0));
            if (! $lines) {
                throw new InventoryProblem('Enter the quantity received for at least one item.');
            }

            $rejected = array_sum(array_map(fn ($l) => (int) ($l['qty_rejected'] ?? 0), $lines));
            $received = array_sum(array_map(fn ($l) => (int) $l['qty_received'], $lines));
            $warehouse = Warehouse::where('company_id', $project->company_id)->find($header['warehouse_id']);

            $grn = GoodsReceivedNote::create([
                'company_id' => $project->company_id,
                'cde_project_id' => $project->id,
                'grn_number' => RecordNumber::next(GoodsReceivedNote::class, 'grn_number', 'GRN-', $project->company_id),
                'purchase_order_id' => $po?->id,
                'supplier_id' => $po?->supplier_id,
                'warehouse_id' => $warehouse?->id ?? throw new InventoryProblem('Choose the store that received the goods.'),
                'status' => $rejected === 0 ? 'accepted' : ($rejected >= $received ? 'rejected' : 'partial'),
                'received_date' => $header['received_date'] ?: now(),
                'delivery_note_ref' => $header['delivery_note_ref'] ?: null,
                'notes' => $header['notes'] ?: null,
                'received_by' => $by->id,
            ]);

            foreach ($lines as $line) {
                $quantity = (int) $line['qty_received'];
                $refused = (int) ($line['qty_rejected'] ?? 0);
                if ($refused > $quantity) {
                    throw new InventoryProblem('You cannot reject more than you received.');
                }
                $accepted = $quantity - $refused;
                $poItem = $po && ! empty($line['po_item_id']) ? $po->items()->find($line['po_item_id']) : null;
                // An ordered line always receives the product that was ordered.
                $productId = $poItem?->product_id ?: ($line['product_id'] ?: null);

                $grn->items()->create([
                    'purchase_order_item_id' => $poItem?->id,
                    'product_id' => $productId,
                    'description' => $line['description'] ?: null,
                    'quantity_expected' => $line['qty_expected'] ?? 0,
                    'quantity_received' => $quantity,
                    'quantity_accepted' => $accepted,
                    'quantity_rejected' => $refused,
                    'condition' => $line['condition'] ?? 'good',
                    'rejection_reason' => ($line['rejection_reason'] ?? null) ?: null,
                ]);

                if ($accepted === 0) {
                    continue;
                }
                $poItem?->increment('quantity_received', $accepted);

                if ($productId) {
                    $this->stock->add($project->company_id, (int) $productId, $warehouse->id, $accepted);
                    $this->track($project, $by, (int) $productId, 'received', $accepted, [
                        'purchase_order_id' => $po?->id,
                        'location' => $warehouse->name,
                        'notes' => 'Received via GRN '.$grn->grn_number,
                    ]);
                }
            }

            if ($po) {
                $items = $po->items()->get();
                if ($items->every(fn ($i) => $i->quantity_received >= $i->quantity_ordered)) {
                    $po->update(['status' => 'received', 'received_date' => now()]);
                } elseif ($items->contains(fn ($i) => $i->quantity_received > 0)) {
                    $po->update(['status' => 'partially_received']);
                }
            }

            return $grn;
        });
    }

    // ─── Issuing ─────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    public function issue(CdeProject $project, User $by, array $data): MaterialIssuance
    {
        return DB::transaction(function () use ($project, $by, $data) {
            $req = MaterialRequisition::where('cde_project_id', $project->id)->lockForUpdate()->find($data['requisition_id']);
            if (! $req || ! in_array($req->status, ['approved', 'partially_issued'], true)) {
                throw new InventoryProblem('Materials can only be issued against an approved requisition.');
            }

            $quantity = (int) $data['quantity'];
            $lines = $req->items()->where('product_id', $data['product_id'])->get();
            if ($lines->isEmpty()) {
                throw new InventoryProblem('That product is not on this requisition.');
            }
            $left = fn ($line) => max(0, (int) ($line->quantity_approved ?? $line->quantity_requested) - (int) $line->quantity_issued);
            if ($quantity > $lines->sum($left)) {
                throw new InventoryProblem("Only {$lines->sum($left)} left to issue on {$req->requisition_number}.");
            }

            $productId = (int) $data['product_id'];
            $this->stock->remove($project->company_id, $productId, (int) $data['warehouse_id'], $quantity);

            if ($data['issued_to'] && ! User::memberOf($project->company_id)->whereKey($data['issued_to'])->exists()) {
                throw new InventoryProblem('Choose someone from your own company to receive the goods.');
            }

            $issuance = MaterialIssuance::create([
                'company_id' => $project->company_id,
                'cde_project_id' => $project->id,
                'issuance_number' => RecordNumber::next(MaterialIssuance::class, 'issuance_number', 'ISS-', $project->company_id),
                'warehouse_id' => $data['warehouse_id'],
                'issued_to' => $data['issued_to'] ?: null,
                'issued_to_name' => $data['issued_to_name'] ?: null,
                'purpose' => $data['purpose'],
                'status' => 'draft',
                'issue_date' => $data['issue_date'] ?: now()->format('Y-m-d'),
                'expected_return_date' => $data['expected_return_date'] ?: null,
                'notes' => $data['notes'] ?: null,
                'created_by' => $by->id,
                'material_requisition_id' => $req->id,
            ]);
            $issuance->items()->create([
                'product_id' => $productId,
                'quantity_issued' => $quantity,
                'condition_on_issue' => $data['condition'] ?? 'good',
            ]);
            // Marked issued only once the items exist: that is what updates BOQ material usage.
            $issuance->update(['status' => 'issued']);

            foreach ($lines as $line) {
                $take = min($quantity, $left($line));
                if ($take > 0) {
                    $line->increment('quantity_issued', $take);
                    $quantity -= $take;
                }
            }
            $req->update(['status' => $req->items()->get()->every(fn ($line) => $left($line) === 0) ? 'issued' : 'partially_issued']);

            $this->track($project, $by, $productId, 'issued', (int) $data['quantity'], [
                'material_issuance_id' => $issuance->id,
                'location' => $issuance->warehouse?->name,
                'notes' => "Issued via {$issuance->issuance_number} against {$req->requisition_number}",
            ]);

            return $issuance;
        });
    }

    // ─── Transfers ───────────────────────────────────────────

    /**
     * Send stock to another store: it leaves the first store now and arrives
     * when the delivery is confirmed (receiveTransfer).
     *
     * @param  array<string, mixed>  $header
     * @param  array<int, array{product_id: int|string, quantity: int|string}>  $lines
     */
    public function sendTransfer(CdeProject $project, User $by, array $header, array $lines): StockTransfer
    {
        return DB::transaction(function () use ($project, $by, $header, $lines) {
            if ((int) $header['from_warehouse_id'] === (int) $header['to_warehouse_id']) {
                throw new InventoryProblem('Choose two different stores.');
            }
            $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['product_id']) && (int) ($l['quantity'] ?? 0) > 0));
            if (! $lines) {
                throw new InventoryProblem('Add at least one product to transfer.');
            }
            if (Warehouse::where('company_id', $project->company_id)
                ->whereKey([$header['from_warehouse_id'], $header['to_warehouse_id']])->count() !== 2) {
                throw new InventoryProblem('Choose stores that belong to this company.');
            }

            $transfer = StockTransfer::create([
                'company_id' => $project->company_id,
                'cde_project_id' => $project->id,
                'transfer_number' => RecordNumber::next(StockTransfer::class, 'transfer_number', 'TRF-', $project->company_id),
                'from_warehouse_id' => $header['from_warehouse_id'],
                'to_warehouse_id' => $header['to_warehouse_id'],
                'status' => 'in_transit',
                'priority' => $header['priority'] ?: 'normal',
                'transfer_date' => now(),
                'requested_date' => now(),
                'shipped_date' => now(),
                'shipped_by' => $by->id,
                'reason' => $header['reason'] ?: null,
                'notes' => $header['notes'] ?: null,
                'created_by' => $by->id,
                'requested_by' => $by->id,
            ]);

            foreach ($lines as $line) {
                $quantity = (int) $line['quantity'];
                $this->stock->remove($project->company_id, (int) $line['product_id'], (int) $header['from_warehouse_id'], $quantity);
                $transfer->items()->create([
                    'product_id' => $line['product_id'],
                    'quantity_requested' => $quantity,
                    'quantity_shipped' => $quantity,
                    'quantity_received' => 0,
                ]);
            }

            $this->deliveryNoteFor($project, $by, $transfer);

            return $transfer;
        });
    }

    /** The delivery note that travels with a transfer; returns the existing one if there is one. */
    public function deliveryNoteFor(CdeProject $project, User $by, StockTransfer $transfer): DeliveryNote
    {
        return DB::transaction(function () use ($project, $by, $transfer) {
            StockTransfer::whereKey($transfer->id)->lockForUpdate()->first();
            if ($existing = $transfer->deliveryNotes()->first()) {
                return $existing;
            }

            $dn = DeliveryNote::create([
                'company_id' => $transfer->company_id,
                'cde_project_id' => $transfer->cde_project_id ?? $project->id,
                'dn_number' => RecordNumber::next(DeliveryNote::class, 'dn_number', 'DN-', $transfer->company_id),
                'stock_transfer_id' => $transfer->id,
                'from_warehouse_id' => $transfer->from_warehouse_id,
                'to_warehouse_id' => $transfer->to_warehouse_id,
                'warehouse_id' => $transfer->from_warehouse_id,
                'destination' => $transfer->toWarehouse?->name ?? 'Destination store',
                'dispatch_date' => now()->format('Y-m-d'),
                'status' => $transfer->status === 'received' ? 'delivered' : 'dispatched',
                'notes' => "For transfer {$transfer->transfer_number}".($transfer->reason ? ": {$transfer->reason}" : ''),
                'dispatched_by' => $by->id,
            ]);
            foreach ($transfer->items()->with('product')->get() as $item) {
                $dn->items()->create([
                    'product_id' => $item->product_id,
                    'description' => $item->product?->name ?? 'Item',
                    'unit' => $item->product?->unit_of_measure ?? 'each',
                    'quantity_dispatched' => $item->quantity_shipped,
                    'quantity_received' => $item->quantity_received,
                    'condition' => 'good',
                ]);
            }
            $transfer->update(['delivery_note_number' => $dn->dn_number]);

            return $dn;
        });
    }

    public function confirmDelivery(CdeProject $project, User $by, int $deliveryNoteId): DeliveryNote
    {
        return DB::transaction(function () use ($project, $by, $deliveryNoteId) {
            $dn = DeliveryNote::where('cde_project_id', $project->id)->lockForUpdate()->find($deliveryNoteId);
            if (! $dn || $dn->status === 'delivered') {
                throw new InventoryProblem('This delivery is already confirmed.');
            }

            foreach ($dn->items as $item) {
                $item->update(['quantity_received' => $item->quantity_dispatched, 'condition' => 'good']);
                if ($item->product_id) {
                    $this->track($project, $by, $item->product_id, 'delivered', $item->quantity_dispatched, [
                        'delivery_note_id' => $dn->id,
                        'milestone_id' => $dn->milestone_id,
                        'location' => $dn->destination,
                    ]);
                }
            }
            $dn->update(['status' => 'delivered', 'delivery_date' => now(), 'received_by_user' => $by->id]);

            if ($dn->stock_transfer_id) {
                $this->arrive($by, $dn->stock_transfer_id);
            }

            return $dn;
        });
    }

    private function arrive(User $by, int $transferId): void
    {
        $transfer = StockTransfer::lockForUpdate()->find($transferId);
        if (! $transfer || in_array($transfer->status, ['received', 'cancelled'], true)) {
            return;
        }

        foreach ($transfer->items as $item) {
            $quantity = (int) $item->quantity_shipped;
            // Transfers made before stock moved on dispatch never left the first store.
            if (! $transfer->shipped_date) {
                $this->stock->remove($transfer->company_id, $item->product_id, $transfer->from_warehouse_id, $quantity);
            }
            $this->stock->add($transfer->company_id, $item->product_id, $transfer->to_warehouse_id, $quantity);
            $item->update(['quantity_received' => $quantity]);
        }

        $transfer->update([
            'status' => 'received',
            'shipped_date' => $transfer->shipped_date ?? now(),
            'received_date' => now(),
            'received_by' => $by->id,
        ]);
    }

    // ─── Stock counts ────────────────────────────────────────

    /** @param array<string, mixed> $data */
    public function adjust(CdeProject $project, User $by, array $data): StockAdjustment
    {
        return DB::transaction(function () use ($project, $by, $data) {
            $after = (int) $data['new_quantity'];
            $before = $this->stock->count($project->company_id, (int) $data['product_id'], (int) $data['warehouse_id'], $after);

            return StockAdjustment::create([
                'company_id' => $project->company_id,
                'cde_project_id' => $project->id,
                'adjustment_number' => RecordNumber::next(StockAdjustment::class, 'adjustment_number', 'ADJ-', $project->company_id),
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'type' => $data['type'],
                'quantity_before' => $before,
                'quantity_after' => $after,
                'quantity_change' => $after - $before,
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?: null,
                'performed_by' => $by->id,
            ]);
        });
    }

    /** @param array<string, mixed> $extra */
    private function track(CdeProject $project, User $by, int $productId, string $stage, float|int|string $quantity, array $extra = []): void
    {
        ProductTracking::create($extra + [
            'company_id' => $project->company_id,
            'cde_project_id' => $project->id,
            'product_id' => $productId,
            'stage' => $stage,
            'quantity' => $quantity,
            'recorded_by' => $by->id,
        ]);
    }
}
