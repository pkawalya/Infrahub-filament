<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stakeholder collaboration:
 *  - hand_off_turns: every turn a party/group/person held a record (turnaround register)
 *  - record_messages: discussion thread + attachments on RFIs and submittals
 *  - submittal_reviews: parallel review of one submittal revision by several parties
 *  - transmittals: addressed to a project party, with a response due date (auto distribution)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hand_off_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->string('turnable_type');
            $table->unsignedBigInteger('turnable_id');
            $table->string('record_type', 30); // rfi, submittal, ncr, change_order, claim, submittal_review
            $table->foreignId('project_party_id')->nullable()->constrained('project_parties')->nullOnDelete();
            $table->foreignId('project_group_id')->nullable()->constrained('project_groups')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 40)->nullable();
            $table->timestamp('started_at');
            $table->date('due_date')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['turnable_type', 'turnable_id', 'ended_at']);
            $table->index(['cde_project_id', 'project_party_id', 'ended_at']);
        });

        Schema::create('record_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->string('messageable_type');
            $table->unsignedBigInteger('messageable_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_party_id')->nullable()->constrained('project_parties')->nullOnDelete();
            $table->string('kind', 20)->default('comment'); // comment, response, review, system
            $table->text('body');
            $table->json('attachments')->nullable(); // [{path, name, size}]
            $table->timestamps();

            $table->index(['messageable_type', 'messageable_id']);
        });

        Schema::create('submittal_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cde_project_id')->constrained('cde_projects')->cascadeOnDelete();
            $table->foreignId('submittal_id')->constrained('submittals')->cascadeOnDelete();
            $table->foreignId('project_party_id')->nullable()->constrained('project_parties')->nullOnDelete();
            $table->string('revision', 20)->nullable();
            $table->string('status', 20)->default('pending'); // pending, responded, cancelled
            $table->string('code', 1)->nullable(); // A, B, C, D
            $table->text('comments')->nullable();
            $table->json('attachments')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['submittal_id', 'status']);
            $table->index(['cde_project_id', 'project_party_id', 'status']);
        });

        Schema::table('submittals', function (Blueprint $table) {
            $table->string('review_code', 1)->nullable()->after('review_comments');
        });

        Schema::table('transmittals', function (Blueprint $table) {
            $table->foreignId('project_party_id')->nullable()->after('to_contact')->constrained('project_parties')->nullOnDelete();
            $table->date('response_due_date')->nullable()->after('purpose');
            $table->foreignId('acknowledged_by')->nullable()->after('acknowledged_at')->constrained('users')->nullOnDelete();
        });

        // Start the register from what is open today: one open turn per record holding the ball.
        $types = [
            'rfi' => ['rfis', \App\Models\Rfi::class],
            'submittal' => ['submittals', \App\Models\Submittal::class],
            'ncr' => ['ncrs', \App\Models\Ncr::class],
            'change_order' => ['change_orders', \App\Models\ChangeOrder::class],
            'claim' => ['claims', \App\Models\Claim::class],
        ];
        $now = now();
        foreach ($types as $type => [$table, $class]) {
            if (! Schema::hasColumn($table, 'ball_in_court_party_id')) {
                continue;
            }
            $hasDue = Schema::hasColumn($table, 'due_date');
            DB::table($table)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNotNull('ball_in_court_party_id')->orWhereNotNull('ball_in_court_user_id')->orWhereNotNull('ball_in_court_group_id'))
                ->orderBy('id')
                ->chunk(500, function ($rows) use ($type, $class, $hasDue, $now) {
                    DB::table('hand_off_turns')->insert($rows->filter(fn ($r) => $r->cde_project_id)->map(fn ($r) => [
                        'company_id' => $r->company_id,
                        'cde_project_id' => $r->cde_project_id,
                        'turnable_type' => $class,
                        'turnable_id' => $r->id,
                        'record_type' => $type,
                        'project_party_id' => $r->ball_in_court_party_id,
                        'project_group_id' => $r->ball_in_court_group_id,
                        'user_id' => $r->ball_in_court_user_id,
                        'status' => $r->status,
                        'started_at' => $r->turn_started_at ?? $r->updated_at ?? $now,
                        'due_date' => $hasDue ? $r->due_date : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->values()->all());
                });
        }
    }

    public function down(): void
    {
        Schema::table('transmittals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('acknowledged_by');
            $table->dropConstrainedForeignId('project_party_id');
            $table->dropColumn('response_due_date');
        });
        Schema::table('submittals', function (Blueprint $table) {
            $table->dropColumn('review_code');
        });
        Schema::dropIfExists('submittal_reviews');
        Schema::dropIfExists('record_messages');
        Schema::dropIfExists('hand_off_turns');
    }
};
