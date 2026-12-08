<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Party lead for weekly summary emails and escalations
        if (Schema::hasTable('project_parties') && ! Schema::hasColumn('project_parties', 'lead_user_id')) {
            Schema::table('project_parties', function (Blueprint $table) {
                $table->foreignId('lead_user_id')->nullable()->after('contact_email')->constrained('users')->nullOnDelete();
            });
        }

        // 2. Claims: project link, notice/determination deadlines, soft deletes
        if (Schema::hasTable('claims')) {
            Schema::table('claims', function (Blueprint $table) {
                if (! Schema::hasColumn('claims', 'cde_project_id')) {
                    $table->foreignId('cde_project_id')->nullable()->after('company_id')->constrained('cde_projects')->nullOnDelete();
                }
                if (! Schema::hasColumn('claims', 'notice_date')) {
                    $table->date('notice_date')->nullable()->after('status');
                }
                if (! Schema::hasColumn('claims', 'due_date')) {
                    $table->date('due_date')->nullable()->after('notice_date');
                }
                if (! Schema::hasColumn('claims', 'determination_due_date')) {
                    $table->date('determination_due_date')->nullable()->after('due_date');
                }
                if (! Schema::hasColumn('claims', 'submitted_at')) {
                    $table->timestamp('submitted_at')->nullable()->after('submitted_by');
                }
                if (! Schema::hasColumn('claims', 'determined_at')) {
                    $table->timestamp('determined_at')->nullable()->after('submitted_at');
                }
                if (! Schema::hasColumn('claims', 'determined_by')) {
                    $table->foreignId('determined_by')->nullable()->after('determined_at')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('claims', 'determination_notes')) {
                    $table->text('determination_notes')->nullable()->after('determined_by');
                }
                if (! Schema::hasColumn('claims', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 3. Change orders: project link & determination due date
        if (Schema::hasTable('change_orders')) {
            Schema::table('change_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('change_orders', 'cde_project_id')) {
                    $table->foreignId('cde_project_id')->nullable()->after('company_id')->constrained('cde_projects')->nullOnDelete();
                }
                if (! Schema::hasColumn('change_orders', 'due_date')) {
                    $table->date('due_date')->nullable()->after('status');
                }
            });
        }

        // 4. Hand-off tracking columns (ball-in-court + escalation)
        foreach (['rfis', 'submittals', 'ncrs', 'change_orders', 'claims'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'ball_in_court_party_id')) {
                    $table->foreignId('ball_in_court_party_id')->nullable()->constrained('project_parties')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'ball_in_court_user_id')) {
                    $table->foreignId('ball_in_court_user_id')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'turn_started_at')) {
                    $table->timestamp('turn_started_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'escalated_at')) {
                    $table->timestamp('escalated_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'escalation_level')) {
                    $table->unsignedTinyInteger('escalation_level')->default(0);
                }
            });
        }

        // 5. ISO 9001 / ISO 19650 record locking & revision sequence
        foreach (['cde_documents', 'rfis', 'submittals', 'ncrs', 'change_orders', 'claims'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'locked_at')) {
                    $table->timestamp('locked_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'locked_by')) {
                    $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'lock_reason')) {
                    $table->string('lock_reason')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'approved_at')) {
                    $table->timestamp('approved_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'approved_by')) {
                    $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'revision_number')) {
                    $table->unsignedInteger('revision_number')->default(1);
                }
            });
        }

        // 6. Immutable revision history table
        if (! Schema::hasTable('record_revisions')) {
            Schema::create('record_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('cde_project_id')->nullable()->constrained('cde_projects')->cascadeOnDelete();
                $table->string('revisable_type');
                $table->unsignedBigInteger('revisable_id');
                $table->string('revision_label', 32);
                $table->text('reason');
                $table->json('snapshot');
                $table->foreignId('revised_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('revised_at');
                $table->timestamps();

                $table->index(['revisable_type', 'revisable_id'], 'record_revisions_morph_idx');
                $table->index(['cde_project_id', 'revised_at'], 'record_revisions_project_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('record_revisions');
    }
};
