<?php

namespace App\Services\Workflows;

use App\Models\CdeActivityLog;
use App\Models\CdeProject;
use App\Models\ProjectGroup;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Models\WorkflowTemplate;
use App\Services\ModuleNotificationService;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Approval in the steps a company admin set (Setup → Approval workflows): who may act, moving on, returning,
 * telling people and reminding them. What is approved, and what that does to the record, is up to the child:
 * DocumentReview for documents and drawings, SheqSignOff for safety and quality records.
 *
 * Refusals are DomainExceptions with a message for the person.
 */
abstract class StepApproval
{
    /** WorkflowTemplate::module_type */
    public const MODULE = '';

    /** Start of the notification names. */
    public const SLUG = '';

    /** Per record class at least: register, returned (status after sending back). */
    protected const STATES = [];

    public function __construct(protected ProjectResponsibilityMatrix $matrix) {}

    // ─── Up to the child ─────────────────────────────────────────

    abstract public function inReview(Model $record): bool;

    /** @return list<int> everyone whose own work this is, so they do not approve it */
    abstract protected function authors(Model $record, WorkflowInstance $review): array;

    /** Whether the workflow's own conditions (besides register and project) fit this record. */
    abstract protected function conditionsFit(array $for, Model $record): bool;

    /** Settings that make a workflow more specific, most important first. */
    abstract protected function conditions(): array;

    abstract protected function mayDecideWithoutSteps(Model $record, User $user, ?CdeProject $project): bool;

    /** The last step is approved. */
    abstract protected function finish(Model $record, User $user, string $text, ?string $note): void;

    abstract protected function move(Model $record, string $status, User $user, string $action, string $text): void;

    abstract public function numberOf(Model $record): string;

    abstract public static function url(Model $record): string;

    // ─── Which workflow applies ──────────────────────────────────

    /** The most specific active workflow: one naming the project comes first, then the other conditions, then the newest. */
    public function workflowFor(Model $record): ?WorkflowTemplate
    {
        $register = $this->states($record)['register'];

        return WorkflowTemplate::withoutGlobalScopes()->with(['steps' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('company_id', $record->company_id)->where('module_type', static::MODULE)->where('is_active', true)->get()
            ->filter(function (WorkflowTemplate $template) use ($record, $register) {
                $for = $template->settings ?? [];

                return $template->steps->isNotEmpty()
                    && (empty($for['registers']) || in_array($register, $for['registers'], true))
                    && (empty($for['projects']) || in_array((int) $record->cde_project_id, array_map('intval', $for['projects']), true))
                    && $this->conditionsFit($for, $record);
            })
            ->sortByDesc(fn ($t) => [...array_map(fn ($key) => ! empty($t->settings[$key]), ['projects', ...$this->conditions(), 'registers']), $t->id])
            ->first();
    }

    // ─── Who may act ─────────────────────────────────────────────

    /** May approve or return the record at its present step. */
    public function canAct(Model $record, User $user): bool
    {
        return $this->inReview($record) && $this->whyNot($record, $user, $record->openReview()->first()) === null;
    }

    protected function whyNot(Model $record, User $user, ?WorkflowInstance $review): ?string
    {
        $project = $this->project($record);
        $refused = 'You cannot approve or return this at its present step.';

        if (! $review) {
            return $this->mayDecideWithoutSteps($record, $user, $project) ? null : $refused;
        }

        $step = $review->currentStep();
        if (! $step || ! ($this->runs($user, $record, $project) || ($project && $this->names($step, $project, $user)))) {
            return $refused;
        }
        if (empty($review->template?->settings['self_approval']) && in_array((int) $user->id, $this->authors($record, $review), true)) {
            return 'Someone else has to check this: it is your own work or you submitted it.';
        }

        return null;
    }

    /** Company admins and the project manager can act at any step, so a review never gets stuck. */
    protected function runs(User $user, Model $record, ?CdeProject $project): bool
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
    protected function names(WorkflowStep $step, CdeProject $project, User $user): bool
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
            'role' => filled($step->approver_role) && ! $this->matrix->isExternal($user, $project) && ($user->user_type === $step->approver_role || $user->hasRole($step->approver_role)),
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
            $this->finish($record, $user, 'Approved'.($step ? " at step \"{$step->name}\"" : '').($note ? ": {$note}" : ''), $note);
            $this->tellSubmitter($review, $record, $user, static::SLUG.'-approved', 'Approved', $note);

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
            $this->tellSubmitter($review, $record, $user, static::SLUG.'-returned', 'Returned for changes', $reason);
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

    // ─── What is waiting ─────────────────────────────────────────

    /**
     * Records of one kind a person may open because a review asks them: it is their step now, or they acted on it earlier.
     *
     * @param  class-string<Model>  $class
     * @return list<int>
     */
    public function idsAsked(string $class, User $user, CdeProject $project): array
    {
        return WorkflowInstance::withoutGlobalScopes()->where('company_id', $project->company_id)->where('approvable_type', $class)
            ->where('status', 'pending')
            ->whereIn('approvable_id', $this->idsOn($class, $project))->get()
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
        return collect(static::STATES)->flatMap(function ($states, $class) use ($project, $user) {
            $reviews = WorkflowInstance::withoutGlobalScopes()->where('company_id', $project->company_id)->where('approvable_type', $class)->where('status', 'pending')
                ->whereIn('approvable_id', $this->idsOn($class, $project))->get();
            $records = $reviews->isEmpty() ? collect() : $class::withoutGlobalScopes()->whereKey($reviews->pluck('approvable_id'))->get()->keyBy('id');

            return $reviews->map(fn ($review) => ['review' => $review, 'record' => $records[$review->approvable_id], 'step' => $review->currentStep()])
                ->filter(fn ($row) => $row['step'] && (! $user || ($this->names($row['step'], $project, $user) && $this->whyNot($row['record'], $user, $row['review']) === null)));
        })->values();
    }

    /** Once a day, for steps past their date. */
    public function remindOverdue(): int
    {
        $sent = 0;
        WorkflowInstance::withoutGlobalScopes()->whereIn('approvable_type', array_keys(static::STATES))->where('status', 'pending')
            ->whereDate('due_date', '<', today())->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subHours(23)))
            ->eachById(function (WorkflowInstance $review) use (&$sent) {
                $record = $this->existing($review->approvable_type::withoutGlobalScopes(), $review->approvable_type)->find($review->approvable_id);
                if ($record && $this->tellApprovers($record, $review, static::SLUG.'-overdue', 'Overdue for your review')) {
                    $sent++;
                }
                $review->update(['reminded_at' => now()]);
            });

        return $sent;
    }

    // ─── Parts ───────────────────────────────────────────────────

    protected function authorizeStep(Model $record, User $user): ?WorkflowInstance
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
    protected function locked(Model $record, \Closure $do): mixed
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

    protected function startStep(Model $record, WorkflowInstance $review): void
    {
        $days = $review->currentStep()?->days;
        $review->fill(['due_date' => $days ? today()->addDays($days) : null, 'reminded_at' => null])->save();
        DB::afterCommit(fn () => $this->tellApprovers($record, $review, static::SLUG.'-requested', 'Waiting for your review'));
    }

    protected function tellApprovers(Model $record, WorkflowInstance $review, string $slug, string $what): bool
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

    protected function tellSubmitter(?WorkflowInstance $review, Model $record, User $by, string $slug, string $what, ?string $note): void
    {
        $to = User::withoutGlobalScopes()->where('is_active', true)->find($review?->submitted_by);
        if ($to && ! $to->is($by)) {
            DB::afterCommit(fn () => $this->tell([$to], $slug, $record, "{$what} by {$by->name}".($note ? ": {$note}" : '.')));
        }
    }

    protected function tell(array $people, string $slug, Model $record, string $body): void
    {
        $number = $this->numberOf($record);
        app(ModuleNotificationService::class)->notify($slug, $people, [
            'title' => "{$number}: {$record->title}", 'body' => $body, 'document_number' => $number, 'document_title' => $record->title,
        ], static::url($record), $record->company_id);
    }

    protected function project(Model $record): ?CdeProject
    {
        return $record->cde_project_id ? CdeProject::withoutGlobalScopes()->find($record->cde_project_id) : null;
    }

    /** Ids of the records of one kind on a project, without deleted ones. */
    private function idsOn(string $class, CdeProject $project): \Illuminate\Database\Query\Builder
    {
        return $this->existing(DB::table((new $class)->getTable())->where('cde_project_id', $project->id), $class)->select('id');
    }

    private function existing($query, string $class)
    {
        return in_array(SoftDeletes::class, class_uses_recursive($class), true) ? $query->whereNull('deleted_at') : $query;
    }

    protected function states(Model $record): array
    {
        return static::STATES[$record::class];
    }
}
