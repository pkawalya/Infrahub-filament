<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-project overrides of the company's project standards (contract form, time limits, working days). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cde_projects', 'standards')) {
            Schema::table('cde_projects', fn (Blueprint $t) => $t->json('standards')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cde_projects', 'standards')) {
            Schema::table('cde_projects', fn (Blueprint $t) => $t->dropColumn('standards'));
        }
    }
};
