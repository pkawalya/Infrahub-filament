<?php

namespace App\Services\Documents;

use App\Models\CdeActivityLog;
use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Models\Drawing;
use App\Models\ProjectGroup;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Models\WorkflowTemplate;
use App\Services\Collaboration\DistributionService;
use App\Services\ModuleNotificationService;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use App\Support\RecordUrl;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one way a document or drawing is submitted, approved and returned: used by the pages, the API,
 * NCR close-out and document submissions alike.
 *
 * A company admin sets the steps (Setup → Approval workflows). Without a workflow for a record there is
 * one step: anyone whose party may approve documents on the project.
 *
 * Refusals are DomainExceptions with a message for the person.
 */
class DocumentReview
{
    public const MODULE = 'Document';

    public const REGISTERS = ['documents' => 'Project documents', 'drawings' => 'Drawing register'];

    /** Spelling differs between the two registers, so both are matched on the first letters given here. */
    public const DISCIPLINES = [
        'architect' => 'Architectural', 'structural' => 'Structural', 'civil' => 'Civil', 'mechanical' => 'Mechanical',
        'electrical' => 'Electrical', 'plumbing' => 'Plumbing', 'landscape' => 'Landscape', 'fire' => 'Fire protection', 'other' => 'Other',
    ];

    private const STATES = [
        CdeDocument::class => ['register' => 'documents', 'from' => ['wip', 'draft', 'revision'], 'review' => 'under_review', 'returned' => 'revision', 'withdrawn' => 'draft'],
        Drawing::class => ['register' => 'drawings', 'from' => ['wip', 'approved'], 'review' => 'for_review', 'returned' => 'wip', 'withdrawn' => 'wip'],
    ];

    public function __construct(private ProjectResponsibilityMatrix $matrix) {}

    // ─── Which workflow applies ──────────────────────────────────

    /** The most specific active workflow: one naming the project wins over one naming the discipline, then the newest. */
    public function workflowFor(Model $record): ?WorkflowTemplate
    {
        $register = $this->states($record)['register'];

        return WorkflowTemplate::withoutGlobalScopes()->with(['steps' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('company_id', $record->company_id)->where('module_type', self::MODULE)->where('is_active', true)->get()
            ->filter(function (WorkflowTemplate $template) use ($record, $register) {
                $for = $template->settings ?? [];

                return $template->steps->isNotEmpty()
                    && (empty($for['registers']) || in_array($register, $for['registers'], true))
                    && (empty($for['projects']) || in_array((int) $record->cde_project_id, array_map('intval', $for['projects']), true))
                    && (empty($for['disciplines']) || collect($for['disciplines'])->contains(fn ($d) => $this->isDiscipline($record->discipline, $d)));
            })
            ->sortByDesc(fn ($t) => [! empty($t->settings['projects']), ! empty($t->settings['disciplines']), ! empty($t->settings['registers']), $t->id])
            ->first();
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

    /** May approve or return the record at its present step. */
    public function canAct(Model $record, User $user): bool
    {
        return $this->inReview($record) && $this->whyNot($record, $user, $record->openReview()->first()) === null;
    }

    private function whyNot(Model $record, User $user, ?WorkflowInstance $review): ?string
    {
        $project = $this->project($record);
        $refused = 'You cannot approve or return this at its present step.';

        if (! $review) {
            $may = $project ? $this->matrix->allows($user, $project, 'approve_document') : $record instanceof Drawing && $user->can('review', $record);

            return $may ? null : $refused;
        }

        $step = $review->currentStep();
        if (! $step || ! ($this->runs($user, $record, $project) || ($project && $this->names($step, $project, $user)))) {
            return $refused;
        }
        if (empty($review->template?->settings['self_approval']) && in_array((int) $user->id, $this->authors($record, $review), true)) {
            return 'Someone else has to check this: you uploaded or submitted it.';
        }

        return null;
    }

    /** @return list<int> everyone whose own work this is: who submitted it, first uploaded or drew it, or supplied the present revision */
    private function authors(Model $record, WorkflowInstance $review): array
    {
        return array_map('intval', array_filter([$review->submitted_by, ...($record instanceof Drawing
            ? [$record->drawn_by, $record->revisions()->where('status', 'current')->latest('id')->value('revised_by')]
            : [$record->uploaded_by, $record->revised_by])]));
    }

    /** Company admins and the project manager can act at any step, so a review never gets stuck. */
    private function runs(User $user, Model $record, ?CdeProject $project): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if ($project && $this->matrix->userPartyRole($user, $project) === 'auditor') {
            return false;
        }

        return ((int) $user->company_id === (int) $record->company_id && $user->canManageCompany())
            || ($project && (int) $project->manager_id === (int) $user->id && ! $this->matrix->isExternal($user, $project));
    }

    /** Whether the step is this person's: by party, group, name or company role, and only while they are on the project. */
    private function names(WorkflowStep $step, CdeProject $project, User $user): bool
    {
        $role = $this->matrix->userPartyRole($user, $project);
        if ($role === 'auditor' || ! $user->is_active || ! app(ProjectVisibility::class)->isOpen($user, $project)) {
            return false; // auditors only read
        }

        return match ($step->approver_type) {
            'user' => (int) $step->assigned_user_id === (int) $user->id,
            'party' => $role !== null && $role === $step->approver_party,
            'group' => (bool) ProjectGroup::withoutGlobalScopes()->where('cde_project_id', $project->id)->where('name', $step->approver_group)->get()
                ->first(fn ($group) => in_array((int) $user->id, $group->currentMemberIds(), true)),
            'role' => ! $this->matrix->isExternal($user, $project) && ($user->user_type === $step->approver_role || $user->hasRole($step->approver_role)),
            default => false,
        };
    }

    /** @return Collection<int, User> the people a step names, else those who run the project */
    public function peopleFor(WorkflowInstance $review, CdeProject $project, Model $record): Collection
    {
        $step = $review->currentStep();
        $people = User::withoutGlobalScopes()->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('id', DB::table('cde_project_members')->where('cde_project_id', $project->id)->select('user_id'))
                ->when($step?->assigned_user_id, fn ($q, $id) => $q->orWhere('id', $id)))->get()
            ->filter(fn (User $user) => $step && $this->names($step, $project, $user));
        if (empty($review->template?->settings['self_approval'])) {
            $people = $people->whereNotIn('id', $this->authors($record, $review));
        }
        if ($people->isNotEmpty()) {
            return $people->values();
        }

        return User::hasLevelIn($project->company_id, ['company_admin'])->where('is_active', true)->get()
            ->when($project->manager_id, fn ($all) => $all->push(User::withoutGlobalScopes()->find($project->manager_id)))
            ->filter()->unique('id')->values();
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

    /** Approves the present step; the last one approves the record. Returns the name of the next step, if there is one. */
    public function approve(Model $record, User $user, ?string $note = null): ?string
    {
        return $this->locked($record, function (Model $record) use ($user, $note) {
            $review = $this->authorizeStep($record, $user);
            $step = $review?->currentStep();
            $review?->note('approved', $user, $note);

            if ($review && $review->current_step_sequence < count($review->allSteps())) {
                $review->current_step_sequence++;
                $this->startStep($record, $review);
                CdeActivityLog::record($record, 'reviewed', "Step \"{$step->name}\" approved".($note ? ": {$note}" : ''));

                return $review->currentStep()->name;
            }

            $review?->update(['status' => 'approved', 'due_date' => null]);
            $this->move($record, 'approved', $user, 'approved', 'Approved'.($step ? " at step \"{$step->name}\"" : '').($note ? ": {$note}" : ''));
            $this->tellSubmitter($review, $record, $user, 'document-review-approved', 'Approved', $note);

            return null;
        });
    }

    public function sendBack(Model $record, User $user, string $reason): void
    {
        if (trim($reason) === '') {
            throw new DomainException('Say what has to change.');
        }
        $this->locked($record, function (Model $record) use ($user, $reason) {
            $review = $this->authorizeStep($record, $user);
            $step = $review?->currentStep();
            $review?->note('returned', $user, $reason);
            $review?->update(['status' => 'rejected', 'due_date' => null]);
            $this->move($record, $this->states($record)['returned'], $user, 'rejected', 'Returned for changes'.($step ? " at step \"{$step->name}\"" : '').": {$reason}");
            $this->tellSubmitter($review, $record, $user, 'document-review-returned', 'Returned for changes', $reason);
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

    /** Ends a review that no longer applies, for example because the file was replaced. */
    public function cancel(Model $record, ?User $user, string $why): void
    {
        foreach ($record->reviews()->where('status', 'pending')->get() as $review) {
            $review->note('cancelled', $user, $why);
            $review->update(['status' => 'cancelled', 'due_date' => null]);
        }
    }

    /** For other records that settle a document as a side effect: only if this person may, otherwise its own review goes on. */
    public function settleLinked(?CdeDocument $document, User $user, ?string $returnedBecause = null): void
    {
        if ($document && $this->canAct($document, $user)) {
            $returnedBecause === null ? $this->approve($document, $user) : $this->sendBack($document, $user, $returnedBecause);
        }
    }

    // ─── What is waiting ─────────────────────────────────────────

    /**
     * Documents a person may open because a review asks them: it is their step now, or they acted on it earlier.
     *
     * @return list<int>
     */
    public function documentIdsAsked(User $user, CdeProject $project): array
    {
        return WorkflowInstance::withoutGlobalScopes()->where('company_id', $project->company_id)->where('approvable_type', CdeDocument::class)
            ->where('status', 'pending')
            ->whereIn('approvable_id', DB::table('cde_documents')->where('cde_project_id', $project->id)->whereNull('deleted_at')->select('id'))->get()
            ->filter(fn (WorkflowInstance $review) => collect($review->audit_log)->contains('actor_id', $user->id)
                || (($step = $review->currentStep()) && $this->names($step, $project, $user)))
            ->pluck('approvable_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Reviews going on in a project; with a person, only those at a step of theirs.
     *
     * @return Collection<int, array{review: WorkflowInstance, record: Model, step: WorkflowStep}>
     */
    public function waiting(CdeProject $project, ?User $user = null): Collection
    {
        return collect(self::STATES)->flatMap(function ($states, $class) use ($project, $user) {
            $table = (new $class)->getTable();
            $reviews = WorkflowInstance::withoutGlobalScopes()->where('company_id', $project->company_id)->where('approvable_type', $class)->where('status', 'pending')
                ->whereIn('approvable_id', DB::table($table)->where('cde_project_id', $project->id)->whereNull('deleted_at')->select('id'))->get();
            $records = $reviews->isEmpty() ? collect() : $class::withoutGlobalScopes()->whereKey($reviews->pluck('approvable_id'))->get()->keyBy('id');

            return $reviews->map(fn ($review) => ['review' => $review, 'record' => $records[$review->approvable_id], 'step' => $review->currentStep()])
                ->filter(fn ($row) => $row['step'] && (! $user || ($this->names($row['step'], $project, $user) && $this->whyNot($row['record'], $user, $row['review']) === null)));
        })->values();
    }

    /** Once a day, for steps past their date. */
    public function remindOverdue(): int
    {
        $sent = 0;
        WorkflowInstance::withoutGlobalScopes()->whereIn('approvable_type', array_keys(self::STATES))->where('status', 'pending')
            ->whereDate('due_date', '<', today())->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subHours(23)))
            ->eachById(function (WorkflowInstance $review) use (&$sent) {
                $record = $review->approvable_type::withoutGlobalScopes()->whereNull('deleted_at')->find($review->approvable_id);
                if ($record && $this->tellApprovers($record, $review, 'document-review-overdue', 'Overdue for your review')) {
                    $sent++;
                }
                $review->update(['reminded_at' => now()]);
            });

        return $sent;
    }

    // ─── Parts ───────────────────────────────────────────────────

    private function authorizeStep(Model $record, User $user): ?WorkflowInstance
    {
        if (! $this->inReview($record)) {
            throw new DomainException('This is not under review any more.');
        }
        $review = $record->openReview()->first();
        if ($why = $this->whyNot($record, $user, $review)) {
            throw new DomainException($why);
        }

        return $review;
    }

    /** Two people pressing at the same moment: the second sees what the first did. */
    private function locked(Model $record, \Closure $do): mixed
    {
        $result = DB::transaction(function () use ($record, $do) {
            $fresh = $record->newQueryWithoutScopes()->lockForUpdate()->findOrFail($record->getKey());

            return $do($fresh);
        });
        $now = $record->newQueryWithoutScopes()->find($record->getKey());
        $record->setRawAttributes($now->getAttributes(), true);
        $record->unsetRelation('openReview');

        return $result;
    }

    private function move(Model $record, string $status, User $user, string $action, string $text): void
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

    private function startStep(Model $record, WorkflowInstance $review): void
    {
        $days = $review->currentStep()?->days;
        $review->fill(['due_date' => $days ? today()->addDays($days) : null, 'reminded_at' => null])->save();
        DB::afterCommit(fn () => $this->tellApprovers($record, $review, 'document-review-requested', 'Waiting for your review'));
    }

    private function tellApprovers(Model $record, WorkflowInstance $review, string $slug, string $what): bool
    {
        $project = $this->project($record);
        if (! $project) {
            return false;
        }
        $step = $review->currentStep();
        $this->tell($this->peopleFor($review, $project, $record)->all(), $slug, $record, "{$what} (step \"{$step?->name}\")"
            .($review->due_date ? ', due '.$review->due_date->format('j M Y') : '').'.');

        return true;
    }

    private function tellSubmitter(?WorkflowInstance $review, Model $record, User $by, string $slug, string $what, ?string $note): void
    {
        $to = User::withoutGlobalScopes()->where('is_active', true)->find($review?->submitted_by);
        if ($to && ! $to->is($by)) {
            DB::afterCommit(fn () => $this->tell([$to], $slug, $record, "{$what} by {$by->name}".($note ? ": {$note}" : '.')));
        }
    }

    private function tell(array $people, string $slug, Model $record, string $body): void
    {
        $number = $record->document_number ?? $record->drawing_number;
        app(ModuleNotificationService::class)->notify($slug, $people, [
            'title' => "{$number}: {$record->title}", 'body' => $body, 'document_number' => $number, 'document_title' => $record->title,
        ], self::url($record), $record->company_id);
    }

    public static function url(Model $record): string
    {
        $url = RecordUrl::for($record);

        return $record instanceof CdeDocument ? $url.(str_contains($url, '?') ? '&' : '?').'doc='.$record->id : $url;
    }

    private function project(Model $record): ?CdeProject
    {
        return $record->cde_project_id ? CdeProject::withoutGlobalScopes()->find($record->cde_project_id) : null;
    }

    private function status(Model $record): string
    {
        return $record instanceof CdeDocument ? CdeDocument::normalizeStatus($record->status) : (string) $record->status;
    }

    private function states(Model $record): array
    {
        return self::STATES[$record::class];
    }
}
