<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The text inside documents (for search, and for AI where the company allows it)
 * and each person's conversations with the assistant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cde_document_indexes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_document_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('file_path', 1000)->nullable(); // the file that was read
            $table->string('status', 20); // ready, no_text, unsupported, missing, failed
            $table->unsignedInteger('pages')->default(0);
            $table->json('insight')->nullable(); // AI summary of this file
            $table->timestamps();
        });

        Schema::create('cde_document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page');
            $table->mediumText('content');
            $table->unique(['cde_document_id', 'page']);
        });

        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10); // user, assistant
            $table->mediumText('content');
            $table->unsignedInteger('tokens')->default(0);
            $table->timestamps();
        });

        Schema::table('companies', fn (Blueprint $table) => $table->boolean('ai_reads_documents')->default(false));
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('ai_reads_documents'));
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('cde_document_pages');
        Schema::dropIfExists('cde_document_indexes');
    }
};
