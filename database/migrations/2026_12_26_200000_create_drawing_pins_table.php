<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drawing_pins')) {
            return;
        }

        Schema::create('drawing_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->foreignId('drawing_id')->constrained('drawings')->cascadeOnDelete();
            $table->unsignedSmallInteger('page_number')->default(1);
            $table->decimal('x_percent', 5, 2);
            $table->decimal('y_percent', 5, 2);
            $table->string('pin_type', 30)->default('note'); // rfi, ncr, snag, note
            $table->string('pinnable_type')->nullable();
            $table->unsignedBigInteger('pinnable_id')->nullable();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('open'); // open, resolved
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'cde_project_id']);
            $table->index(['drawing_id', 'page_number', 'status']);
            $table->index(['pinnable_type', 'pinnable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drawing_pins');
    }
};
