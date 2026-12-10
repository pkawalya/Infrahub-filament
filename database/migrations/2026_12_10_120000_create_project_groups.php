<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project groups: named teams inside a project (e.g. "Design review panel",
 * "QA team") that people can belong to alongside their party. A group can
 * be given extra permissions, chosen as "who acts next" in review routing,
 * and named as the approver of an approval-chain step.
 */
return new class extends Migration
{
    protected array $handOffTables = ['rfis', 'submittals', 'ncrs', 'change_orders', 'claims'];

    public function up(): void
    {
        Schema::create('project_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->foreignId('lead_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('capabilities')->nullable();
            $table->timestamps();

            $table->unique(['cde_project_id', 'name'], 'project_groups_name_unique');
        });

        Schema::create('project_group_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_group_id')->constrained('project_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_group_id', 'user_id'], 'project_group_user_unique');
        });

        foreach ($this->handOffTables as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'ball_in_court_group_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->foreignId('ball_in_court_group_id')->nullable()->after('ball_in_court_user_id')
                        ->constrained('project_groups')->nullOnDelete();
                });
            }
        }

        if (! Schema::hasColumn('workflow_steps', 'approver_group')) {
            Schema::table('workflow_steps', function (Blueprint $table) {
                $table->string('approver_group', 80)->nullable()->after('approver_role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('workflow_steps', 'approver_group')) {
            Schema::table('workflow_steps', fn (Blueprint $table) => $table->dropColumn('approver_group'));
        }

        foreach ($this->handOffTables as $name) {
            if (Schema::hasColumn($name, 'ball_in_court_group_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('ball_in_court_group_id');
                });
            }
        }

        Schema::dropIfExists('project_group_user');
        Schema::dropIfExists('project_groups');
    }
};
