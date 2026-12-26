<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_templates', function (Blueprint $table) {
            // Document workflows: which registers, projects and disciplines they apply to, and self-approval.
            $table->json('settings')->nullable()->after('is_active');
        });

        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->string('approver_party', 40)->nullable()->after('approver_group');
            $table->unsignedSmallInteger('days')->nullable()->after('approver_party');
        });

        Schema::table('workflow_instances', function (Blueprint $table) {
            // The steps as they were when the review started: later changes to the template do not touch it.
            $table->json('steps')->nullable()->after('current_step_sequence');
            $table->foreignId('submitted_by')->nullable()->after('steps')->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable()->after('submitted_by');
            $table->timestamp('reminded_at')->nullable()->after('due_date');
            // Deleting a template must not delete the record of past approvals.
            $table->dropForeign(['workflow_template_id']);
            $table->unsignedBigInteger('workflow_template_id')->nullable()->change();
            $table->foreign('workflow_template_id')->references('id')->on('workflow_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Reviews whose template was deleted cannot exist in the old structure, so the link stays optional.
        Schema::table('workflow_instances', function (Blueprint $table) {
            $table->dropForeign(['submitted_by']);
            $table->dropColumn(['steps', 'submitted_by', 'due_date', 'reminded_at']);
        });
        Schema::table('workflow_steps', fn (Blueprint $table) => $table->dropColumn(['approver_party', 'days']));
        Schema::table('workflow_templates', fn (Blueprint $table) => $table->dropColumn('settings'));
    }
};
