<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who supplied the present revision, so that person does not approve it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cde_documents', function (Blueprint $table) {
            $table->foreignId('revised_by')->nullable()->after('uploaded_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cde_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('revised_by');
        });
    }
};
