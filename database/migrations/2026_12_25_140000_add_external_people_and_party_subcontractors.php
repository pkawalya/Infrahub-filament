<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * People from outside the company ("External" access level) may open their
 * projects and nothing else. A party can point at a subcontractor record, so
 * its people see that subcontractor's packages only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_parties', function (Blueprint $table) {
            $table->foreignId('subcontractor_id')->nullable()->after('linked_company_id')->constrained()->nullOnDelete();
        });

        $role = Role::firstOrCreate(['name' => 'external', 'guard_name' => 'web', 'company_id' => null]);
        $role->syncPermissions(array_map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']),
            ['view_any_cde::project', 'view_cde::project']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'external')->whereNull('company_id')->delete();

        Schema::table('project_parties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subcontractor_id');
        });
    }
};
