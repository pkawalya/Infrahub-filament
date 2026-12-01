<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant isolation for child records.
 *
 * These tables had no company_id, so they were only "scoped" through their
 * parent — any query loading them directly could cross companies. This adds
 * company_id, backfills it from the parent row, and indexes it. The models
 * get BelongsToCompany + InheritsCompanyFromParent.
 *
 * Order matters: a table is backfilled after the parent it reads from.
 */
return new class extends Migration
{
    /** table => [[foreign key column, parent table], …] — first non-null parent wins. */
    protected array $children = [
        'asset_assignments' => [['asset_id', 'assets']],
        'asset_maintenance_logs' => [['asset_id', 'assets']],
        'boq_items' => [['boq_id', 'boqs']],
        'boq_material_usages' => [['boq_item_id', 'boq_items']],
        'boq_revisions' => [['boq_id', 'boqs']],
        'cde_document_comments' => [['cde_document_id', 'cde_documents'], ['cde_folder_id', 'cde_folders']],
        'cde_document_versions' => [['cde_document_id', 'cde_documents']],
        'daily_site_log_tasks' => [['daily_site_log_id', 'daily_site_logs']],
        'delivery_note_items' => [['delivery_note_id', 'delivery_notes']],
        'document_shares' => [['cde_document_id', 'cde_documents']],
        'drawing_revisions' => [['drawing_id', 'drawings']],
        'estimation_items' => [['estimation_id', 'estimations']],
        'grn_items' => [['goods_received_note_id', 'goods_received_notes']],
        'inspection_checklist_items' => [['inspection_template_id', 'inspection_templates']],
        'invoice_items' => [['invoice_id', 'invoices']],
        'material_issuance_items' => [['material_issuance_id', 'material_issuances']],
        'material_requisition_items' => [['material_requisition_id', 'material_requisitions']],
        'purchase_order_items' => [['purchase_order_id', 'purchase_orders']],
        'quotation_items' => [['quotation_id', 'quotations']],
        'stock_levels' => [['warehouse_id', 'warehouses'], ['product_id', 'products']],
        'stock_transfer_items' => [['stock_transfer_id', 'stock_transfers']],
        'task_dependencies' => [['task_id', 'tasks']],
        'transmittal_items' => [['transmittal_id', 'transmittals']],
        'workflow_steps' => [['workflow_template_id', 'workflow_templates']],
        'workflow_logs' => [['workflow_instance_id', 'workflow_instances']],
        'work_order_appointments' => [['work_order_id', 'work_orders']],
        'work_order_items' => [['work_order_id', 'work_orders']],
        'work_order_tasks' => [['work_order_id', 'work_orders']],
    ];

    public function up(): void
    {
        foreach (array_keys($this->children) as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'company_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
                });
            }
        }

        $this->backfill();
    }

    /** Fill company_id from the parent row wherever it is still null. Idempotent. */
    public function backfill(): void
    {
        foreach ($this->children as $table => $parents) {
            if (! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            foreach ($parents as [$column, $parent]) {
                DB::table($table)
                    ->whereNull("{$table}.company_id")
                    ->whereNotNull("{$table}.{$column}")
                    ->update([
                        'company_id' => DB::table($parent)
                            ->select("{$parent}.company_id")
                            ->whereColumn("{$parent}.id", "{$table}.{$column}")
                            ->limit(1),
                    ]);
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->children) as $table) {
            if (Schema::hasColumn($table, 'company_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropConstrainedForeignId('company_id');
                });
            }
        }
    }
};
