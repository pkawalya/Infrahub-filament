<?php

namespace App\Services\Documents;

use App\Models\CdeActivityLog;
use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Models\Drawing;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Services\Collaboration\DistributionService;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Workflows\StepApproval;
use App\Support\RecordUrl;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The one way a document or drawing is submitted, approved and returned: used by the pages, the API,
 * NCR close-out and document submissions alike.
 *
 * A company admin sets the steps (Setup → Approval workflows). Without a workflow for a record there is
 * one step: anyone whose party may approve documents on the project.
 *
 * Refusals are DomainExceptions with a message for the person.
 */
class DocumentReview extends StepApproval
{
    public const MODULE = 'Document';

    public const SLUG = 'document-review';

    public const REGISTERS = ['documents' => 'Project documents', 'drawings' => 'Drawing register'];

    /** Spelling differs between the two registers, so both are matched on the first letters given here. */
    public const DISCIPLINES = [
        'architect' => 'Architectural', 'structural' => 'Structural', 'civil' => 'Civil', 'mechanical' => 'Mechanical',
        'electrical' => 'Electrical', 'plumbing' => 'Plumbing', 'landscape' => 'Landscape', 'fire' => 'Fire protection', 'other' => 'Other',
    ];

    protected const STATES = [
        CdeDocument::class => ['register' => 'documents', 'from' => ['wip', 'draft', 'revision'], 'review' => 'under_review', 'returned' => 'revision', 'withdrawn' => 'draft'],
        Drawing::class => ['register' => 'drawings', 'from' => ['wip', 'approved'], 'review' => 'for_review', 'returned' => 'wip', 'withdrawn' => 'wip'],
    ];

    // ─── Which workflow applies ──────────────────────────────────

    protected function conditions(): array
    {
        return ['disciplines'];
    }

    protected function conditionsFit(array $for, Model $record): bool
    {
        return empty($for['disciplines']) || collect($for['disciplines'])->contains(fn ($d) => $this->isDiscipline($record->discipline, $d));
    }

    protected function mayDecideWithoutSteps(Model $record, User $user, ?CdeProject $project): bool
    {
        return $project ? $this->matrix->allows($user, $project, 'approve_document') : $record instanceof Drawing && $user->can('review', $record);
    }

    protected function finish(Model $record, User $user, string $text, ?string $note): void
    {
        $this->move($record, 'approved', $user, 'approved', $text);

        if ($record->company_id) {
            $companyId = (int) $record->company_id;
            $payload = [
                'id' => $record->id,
                'number' => $this->numberOf($record),
                'title' => $record->title,
                'project_id' => $record->cde_project_id,
                'approved_by' => $user->id,
            ];

            DB::afterCommit(function () use ($companyId, $payload): void {
                try {
                    app(WebhookDispatcher::class)->dispatch($companyId, 'document.approved', $payload);
                } catch (\Throwable $e) {
                    Log::warning('Failed to dispatch document.approved webhook', [
                        'company_id' => $companyId,
                        'document_id' => $payload['id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }
    }

    public function numberOf(Model $record): string
    {
        return (string) ($record->document_number ?? $record->drawing_number);
    }

    /** A discipline nobody knows (the API takes any text) counts as each of them, so a spelling never avoids a workflow. */
    private function isDiscipline(?string $given, string $wanted): bool
    {
        $given = strtolower(trim((string) $given)) ?: 'other';
        $known = collect(array_keys(self::DISCIPLINES))->first(fn ($discipline) => str_starts_with($given, $discipline));

        return $known === null || $known === $wanted;
    }

    public function inReview(Model $record): bool
    {
        return $this->status($record) === $this->states($record)['review'];
    }

    /** Whether approval has to go step by step: a review is going on, or would start on submitting. */
    public function followsWorkflow(Model $record): bool
    {
        return $record->openReview()->exists() || $this->workflowFor($record) !== null;
    }

    /** What a new document may start as: one already approved elsewhere can be registered so, unless a workflow has to approve it. */
    public function startingStatus(CdeProject $project, ?string $discipline, string $wanted, User $user): string
    {
        $new = new CdeDocument(['company_id' => $project->company_id, 'cde_project_id' => $project->id, 'discipline' => $discipline]);

        return in_array(CdeDocument::normalizeStatus($wanted), CdeDocument::REVIEWED, true) && $this->workflowFor($new) && ! $this->runs($user, $new, $project)
            ? 'under_review' : $wanted;
    }

    // ─── Who may act ─────────────────────────────────────────────

    public function canSubmit(Model $record, User $user): bool
    {
        $project = $this->project($record);

        return in_array($this->status($record), $this->states($record)['from'], true)
            // Reopening an approved drawing is for reviewers.
            && ($project ? $this->matrix->allows($user, $project, $this->status($record) === 'approved' ? 'approve_document' : 'upload_document') : $record instanceof Drawing && $user->can('update', $record));
    }

    /** @return list<int> everyone whose own work this is: who submitted it, first uploaded or drew it, or supplied the present revision */
    protected function authors(Model $record, WorkflowInstance $review): array
    {
        return array_map('intval', array_filter([$review->submitted_by, ...($record instanceof Drawing
            ? [$record->drawn_by, $record->revisions()->where('status', 'current')->latest('id')->value('revised_by')]
            : [$record->uploaded_by, $record->revised_by])]));
    }

    // ─── Acting ──────────────────────────────────────────────────

    public function submit(Model $record, User $user, ?string $note = null): void
    {
        $this->locked($record, function (Model $record) use ($user, $note) {
            if (! $this->canSubmit($record, $user)) {
                throw new DomainException('This cannot be submitted for review by you, or not from its present status.');
            }
            $this->cancel($record, $user, 'Submitted again');
            $workflow = $this->workflowFor($record);
            $review = $workflow ? $record->reviews()->create([
                'company_id' => $record->company_id, 'workflow_template_id' => $workflow->id, 'current_step_sequence' => 1, 'status' => 'pending',
                'submitted_by' => $user->id, 'audit_log' => [], 'steps' => WorkflowInstance::snapshot($workflow),
            ]) : null;

            $this->move($record, $this->states($record)['review'], $user, 'submitted', 'Submitted for review'
                .($workflow ? " ({$workflow->name})" : '').($note ? ": {$note}" : ''));
            $review && $this->startStep($record, $review);
        });
    }

    /** The submitter takes it back before it is decided. */
    public function canWithdraw(Model $record, User $user): bool
    {
        $project = $this->project($record);

        return $this->inReview($record) && $project && $this->matrix->allows($user, $project, 'upload_document')
            && in_array($user->id, [(int) $record->openReview()->value('submitted_by'), (int) ($record->uploaded_by ?? $record->drawn_by)], true);
    }

    public function withdraw(Model $record, User $user): void
    {
        $this->locked($record, function (Model $record) use ($user) {
            if (! $this->canWithdraw($record, $user)) {
                throw new DomainException('Only the person who submitted this can take it back, while it is under review.');
            }
            $this->cancel($record, $user, 'Taken back');
            $this->move($record, $this->states($record)['withdrawn'], $user, 'withdrawn', 'Taken back from review');
        });
    }

    /** For other records that settle a document as a side effect: only if this person may, otherwise its own review goes on. */
    public function settleLinked(?CdeDocument $document, User $user, ?string $returnedBecause = null): void
    {
        if ($document && $this->canAct($document, $user)) {
            $returnedBecause === null ? $this->approve($document, $user) : $this->sendBack($document, $user, $returnedBecause);
        }
    }

    // ─── Parts ───────────────────────────────────────────────────

    protected function move(Model $record, string $status, User $user, string $action, string $text): void
    {
        $from = $record->status;
        if ($record instanceof Drawing) {
            $record->transitionTo($status);
        } else {
            $record->update(['status' => $status]);
        }
        CdeActivityLog::record($record, $action, $text, ['from' => $from, 'to' => $status]);
        if ($record instanceof CdeDocument) {
            DB::afterCommit(fn () => app(DistributionService::class)->onDocumentStatus($record, $status, $user));
        }
    }

    public static function url(Model $record): string
    {
        $url = RecordUrl::for($record);

        return $record instanceof CdeDocument ? $url.(str_contains($url, '?') ? '&' : '?').'doc='.$record->id : $url;
    }

    private function status(Model $record): string
    {
        return $record instanceof CdeDocument ? CdeDocument::normalizeStatus($record->status) : (string) $record->status;
    }
}
