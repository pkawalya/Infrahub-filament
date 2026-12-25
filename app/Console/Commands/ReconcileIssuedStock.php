<?php

namespace App\Console\Commands;

use App\Models\MaterialIssuanceItem;
use App\Models\StockAdjustment;
use App\Models\StockLevel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time correction. Issuing materials used to move the quantity to
 * "reserved" and leave it on hand, so issued goods still counted as stock.
 *
 * Takes off what was issued since the last stock count (a count already
 * reflects earlier issues) and clears the reservation. Previews unless --apply.
 */
class ReconcileIssuedStock extends Command
{
    protected $signature = 'inventory:reconcile-issued {--company= : Only this company id} {--apply : Save the corrections}';

    protected $description = 'Correct stock levels that still count issued materials as on hand';

    public function handle(): int
    {
        $rows = [];
        $review = 0;

        $levels = StockLevel::withoutGlobalScopes()->where('quantity_reserved', '>', 0)
            ->when($this->option('company'), fn ($q, $id) => $q->whereHas('warehouse', fn ($w) => $w->withoutGlobalScopes()->where('company_id', $id)))
            ->pluck('id');

        foreach ($levels as $id) {
            DB::transaction(function () use ($id, &$rows, &$review) {
                $level = StockLevel::withoutGlobalScopes()->lockForUpdate()->find($id);
                $issued = fn ($since = null) => (int) MaterialIssuanceItem::withoutGlobalScopes()
                    ->join('material_issuances as i', 'i.id', '=', 'material_issuance_items.material_issuance_id')
                    ->where('i.warehouse_id', $level->warehouse_id)
                    ->where('material_issuance_items.product_id', $level->product_id)
                    ->when($since, fn ($q) => $q->where('i.created_at', '>', $since))
                    ->sum('material_issuance_items.quantity_issued');
                $counted = StockAdjustment::withoutGlobalScopes()->where('warehouse_id', $level->warehouse_id)
                    ->where('product_id', $level->product_id)->max('created_at');

                $onHand = $level->quantity_on_hand - $issued($counted);
                // Only touch rows the issue records fully explain.
                $clear = $issued() === (int) $level->quantity_reserved && $onHand >= 0;
                $rows[] = [$level->warehouse_id, $level->product_id, $level->quantity_on_hand, $level->quantity_reserved,
                    $clear ? $onHand : '-', $clear ? 'correct' : 'count this item by hand'];

                if (! $clear) {
                    $review++;
                } elseif ($this->option('apply')) {
                    $level->update(['quantity_on_hand' => $onHand, 'quantity_reserved' => 0, 'quantity_available' => $onHand]);
                }
            });
        }

        $this->table(['Store', 'Product', 'On hand now', 'Reserved now', 'On hand after', 'Result'], $rows);
        $this->info(count($rows) - $review.' to correct, '.$review.' to count by hand. '.($this->option('apply') ? 'Saved.' : 'Preview only: add --apply to save.'));

        return self::SUCCESS;
    }
}
