<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addIndex(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return;
            }
        }
        try {
            Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
        } catch (\Throwable) {
            // Index already exists — safe to ignore.
        }
    }

    private function dropIndex(string $table, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        try {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
        } catch (\Throwable) {
            // Already dropped.
        }
    }

    public function up(): void
    {
        $this->addIndex('cde_documents', ['cde_project_id', 'cde_folder_id', 'created_at'], 'idx_cde_docs_proj_folder_created');
        $this->addIndex('cde_documents', ['cde_project_id', 'status'], 'idx_cde_docs_proj_status');
        $this->addIndex('cde_documents', ['cde_project_id', 'due_date'], 'idx_cde_docs_proj_due');

        $this->addIndex('cde_folders', ['cde_project_id', 'parent_id', 'sort_order'], 'idx_cde_folders_proj_parent_sort');

        $this->addIndex('cde_document_comments', ['cde_document_id', 'is_resolved', 'parent_id'], 'idx_cde_doc_comments_doc_res_parent');
        $this->addIndex('cde_document_comments', ['cde_folder_id', 'parent_id'], 'idx_cde_doc_comments_folder_parent');
        $this->addIndex('cde_document_comments', ['created_at'], 'idx_cde_doc_comments_created');

        $this->addIndex('transmittals', ['cde_project_id', 'created_at'], 'idx_transmittals_proj_created');
        $this->addIndex('transmittals', ['cde_project_id', 'status', 'project_party_id'], 'idx_transmittals_proj_status_party');

        $this->addIndex('cde_projects', ['company_id', 'status', 'created_at'], 'idx_cde_projects_comp_status_created');

        $this->addIndex('rfis', ['cde_project_id', 'due_date'], 'idx_rfis_proj_due');
        $this->addIndex('submittals', ['cde_project_id', 'due_date'], 'idx_submittals_proj_due');
        $this->addIndex('ncrs', ['cde_project_id', 'due_date'], 'idx_ncrs_proj_due');
        $this->addIndex('change_orders', ['cde_project_id', 'due_date'], 'idx_change_orders_proj_due');
        $this->addIndex('claims', ['cde_project_id', 'due_date'], 'idx_claims_proj_due');

        $this->addIndex('hand_off_turns', ['cde_project_id', 'ended_at', 'record_type'], 'idx_handoff_turns_proj_ended_type');
        $this->addIndex('document_submissions', ['cde_project_id', 'due_date'], 'idx_doc_submissions_proj_due');
        $this->addIndex('submittal_reviews', ['cde_project_id', 'due_date'], 'idx_submittal_reviews_proj_due');
    }

    public function down(): void
    {
        $this->dropIndex('cde_documents', 'idx_cde_docs_proj_folder_created');
        $this->dropIndex('cde_documents', 'idx_cde_docs_proj_status');
        $this->dropIndex('cde_documents', 'idx_cde_docs_proj_due');
        $this->dropIndex('cde_folders', 'idx_cde_folders_proj_parent_sort');
        $this->dropIndex('cde_document_comments', 'idx_cde_doc_comments_doc_res_parent');
        $this->dropIndex('cde_document_comments', 'idx_cde_doc_comments_folder_parent');
        $this->dropIndex('cde_document_comments', 'idx_cde_doc_comments_created');
        $this->dropIndex('transmittals', 'idx_transmittals_proj_created');
        $this->dropIndex('transmittals', 'idx_transmittals_proj_status_party');
        $this->dropIndex('cde_projects', 'idx_cde_projects_comp_status_created');
        $this->dropIndex('rfis', 'idx_rfis_proj_due');
        $this->dropIndex('submittals', 'idx_submittals_proj_due');
        $this->dropIndex('ncrs', 'idx_ncrs_proj_due');
        $this->dropIndex('change_orders', 'idx_change_orders_proj_due');
        $this->dropIndex('claims', 'idx_claims_proj_due');
        $this->dropIndex('hand_off_turns', 'idx_handoff_turns_proj_ended_type');
        $this->dropIndex('document_submissions', 'idx_doc_submissions_proj_due');
        $this->dropIndex('submittal_reviews', 'idx_submittal_reviews_proj_due');
    }
};
