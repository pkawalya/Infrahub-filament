<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sheq_risk_assessments')) {
            return;
        }

        Schema::create('sheq_risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->foreignId('cde_document_id')->nullable()->constrained('cde_documents')->nullOnDelete();
            $table->string('risk_number', 50);
            $table->string('title');
            $table->string('category', 40)->default('safety'); // safety, health, environmental, quality, social
            $table->string('activity')->nullable();
            $table->text('hazard');
            $table->string('affected_persons')->nullable();

            // Inherent risk (1–5)
            $table->unsignedTinyInteger('likelihood')->default(3);
            $table->unsignedTinyInteger('severity')->default(3);
            $table->unsignedTinyInteger('risk_score')->default(9);
            $table->string('risk_level', 20)->default('medium');

            $table->text('controls')->nullable();
            $table->string('ppe_required')->nullable();

            // Residual risk after controls (1–5)
            $table->unsignedTinyInteger('residual_likelihood')->default(2);
            $table->unsignedTinyInteger('residual_severity')->default(2);
            $table->unsignedTinyInteger('residual_score')->default(4);
            $table->string('residual_level', 20)->default('low');

            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('review_date')->nullable();
            $table->string('status', 30)->default('open'); // open, controlled, under_review, closed
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'cde_project_id', 'status']);
            $table->unique(['company_id', 'risk_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sheq_risk_assessments');
    }
};
