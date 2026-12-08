<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who owes what on a project.
 *
 *  project_parties            the organisations on a project (client,
 *                             consultant, contractor, auditor…); members
 *                             belong to one (cde_project_members.project_party_id)
 *  project_obligations        records a party must produce on a schedule
 *                             (daily diary, weekly safety inspection…)
 *  project_obligation_items   one row per expected record and period: due,
 *                             met (by which record, on time or late),
 *                             missed, or waived (with a reason)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->string('name');
            $table->string('role', 30); // client | consultant | supervisor | main_contractor | subcontractor | auditor | other
            $table->foreignId('linked_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('contact_email')->nullable();
            $table->timestamps();
            $table->unique(['cde_project_id', 'name']);
        });

        Schema::table('cde_project_members', function (Blueprint $table) {
            $table->foreignId('project_party_id')->nullable()->after('role')->constrained('project_parties')->nullOnDelete();
        });

        Schema::create('project_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->foreignId('project_party_id')->nullable()->constrained('project_parties')->nullOnDelete();
            $table->string('record_type', 40);   // key in App\Services\Obligations\RecordTypes
            $table->string('frequency', 20);     // daily | weekly | monthly
            $table->json('weekdays')->nullable(); // daily: ISO days that count (1=Mon … 7=Sun)
            $table->unsignedTinyInteger('grace_days')->default(1);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['cde_project_id', 'record_type', 'project_party_id'], 'project_obligations_unique');
        });

        Schema::create('project_obligation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_obligation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date');
            $table->string('status', 10)->default('due'); // due | met | missed | waived
            $table->unsignedBigInteger('met_by_id')->nullable(); // row id in the record type's table
            $table->timestamp('met_at')->nullable();
            $table->boolean('met_late')->default(false);
            $table->string('waived_reason')->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('missed_notified_at')->nullable();
            $table->timestamps();
            $table->unique(['project_obligation_id', 'period_start'], 'obligation_items_period_unique');
            $table->index(['cde_project_id', 'status', 'due_date'], 'obligation_items_project_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_obligation_items');
        Schema::dropIfExists('project_obligations');
        Schema::table('cde_project_members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_party_id');
        });
        Schema::dropIfExists('project_parties');
    }
};
