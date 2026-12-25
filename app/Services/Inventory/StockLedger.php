<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes how much stock a store holds.
 *
 * Every change locks the stock row first, so call these inside a transaction
 * together with the record that explains the change.
 */
class StockLedger
{
    public function add(int $companyId, int $productId, int $warehouseId, int $quantity): StockLevel
    {
        $stock = $this->locked($companyId, $productId, $warehouseId);
        $stock->update([
            'quantity_on_hand' => $stock->quantity_on_hand + $quantity,
            'quantity_available' => $stock->quantity_available + $quantity,
        ]);

        return $stock;
    }

    public function remove(int $companyId, int $productId, int $warehouseId, int $quantity): StockLevel
    {
        $stock = $this->locked($companyId, $productId, $warehouseId);

        if ($stock->quantity_available < $quantity) {
            throw new InventoryProblem(sprintf(
                'Not enough %s in %s: %d available, %d needed.',
                $stock->product?->name ?? 'stock', $stock->warehouse?->name ?? 'this store', $stock->quantity_available, $quantity,
            ));
        }

        $stock->update([
            'quantity_on_hand' => $stock->quantity_on_hand - $quantity,
            'quantity_available' => $stock->quantity_available - $quantity,
        ]);

        return $stock;
    }

    /** Set the counted quantity. Returns the quantity held before. */
    public function count(int $companyId, int $productId, int $warehouseId, int $quantity): int
    {
        $stock = $this->locked($companyId, $productId, $warehouseId);
        $before = (int) $stock->quantity_on_hand;
        $stock->update([
            'quantity_on_hand' => $quantity,
            'quantity_available' => max(0, $quantity - $stock->quantity_reserved),
        ]);

        return $before;
    }

    private function locked(int $companyId, int $productId, int $warehouseId): StockLevel
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Stock changes must run inside a database transaction.');
        }

        if (! Product::withoutGlobalScopes()->where('company_id', $companyId)->whereKey($productId)->exists()
            || ! Warehouse::withoutGlobalScopes()->where('company_id', $companyId)->whereKey($warehouseId)->exists()) {
            throw new InventoryProblem('Choose a product and a store that belong to this company.');
        }

        $stock = StockLevel::withoutGlobalScopes()->firstOrCreate(
            ['product_id' => $productId, 'warehouse_id' => $warehouseId],
            ['quantity_on_hand' => 0, 'quantity_reserved' => 0, 'quantity_available' => 0],
        );

        return StockLevel::withoutGlobalScopes()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
    }
}
