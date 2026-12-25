<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every company numbers its goods received notes from GRN-00001. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->unique(['company_id', 'grn_number']);
            $table->dropUnique(['grn_number']);
        });
    }

    public function down(): void
    {
        Schema::table('goods_received_notes', function (Blueprint $table) {
            $table->unique('grn_number');
            $table->index('company_id');
            $table->dropUnique(['company_id', 'grn_number']);
        });
    }
};
