<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company accounts: one person (one email) can belong to several
 * companies, with a different access level and roles in each.
 *
 * company_user already records membership + access level (user_type).
 * This adds the roles held IN THAT COMPANY, backfilled from each user's
 * current roles for their current company, and repairs project members
 * whose account belonged to a different company (they could not open the
 * project they were invited to): they become members of the project's
 * company, so they can switch to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('company_user', 'role_ids')) {
            Schema::table('company_user', function (Blueprint $table) {
                $table->json('role_ids')->nullable()->after('user_type');
            });
        }

        $platformRoles = DB::table('roles')->whereIn('name', ['super_admin', 'panel_user'])->pluck('id')->all();

        // Roles held now belong to the user's current company.
        foreach (DB::table('users')->whereNotNull('company_id')->get(['id', 'company_id', 'user_type']) as $user) {
            $roleIds = DB::table('model_has_roles')
                ->where('model_type', 'App\\Models\\User')
                ->where('model_id', $user->id)
                ->whereNotIn('role_id', $platformRoles)
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            DB::table('company_user')->updateOrInsert(
                ['company_id' => $user->company_id, 'user_id' => $user->id],
                ['role_ids' => json_encode($roleIds), 'user_type' => $user->user_type, 'updated_at' => now()]
            );
        }

        // Project members from another company: give them a membership in
        // the project's company so the project becomes reachable.
        $crossCompany = DB::table('cde_project_members')
            ->join('cde_projects', 'cde_projects.id', '=', 'cde_project_members.cde_project_id')
            ->join('users', 'users.id', '=', 'cde_project_members.user_id')
            ->whereColumn('users.company_id', '!=', 'cde_projects.company_id')
            ->get(['users.id as user_id', 'cde_projects.company_id']);

        $memberRole = DB::table('roles')->whereNull('company_id')->where('name', 'member')->value('id');

        foreach ($crossCompany as $row) {
            $exists = DB::table('company_user')->where(['company_id' => $row->company_id, 'user_id' => $row->user_id])->exists();
            if (! $exists) {
                DB::table('company_user')->insert([
                    'company_id' => $row->company_id,
                    'user_id' => $row->user_id,
                    'user_type' => 'member',
                    'role_ids' => json_encode($memberRole ? [(int) $memberRole] : []),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_user', 'role_ids')) {
            Schema::table('company_user', fn (Blueprint $table) => $table->dropColumn('role_ids'));
        }
    }
};
