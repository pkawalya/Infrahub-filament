<?php

namespace App\Services\Sheq;

use App\Models\CdeActivityLog;
use App\Models\CdeProject;
use App\Models\Ncr;
use App\Models\SafetyIncident;
use App\Models\SafetyInspection;
use App\Models\SnagItem;
use App\Models\SocialRecord;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Services\Workflows\StepApproval;
use App\Support\RecordUrl;
use App\Support\Tenancy;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Closing out safety, health, environment and quality records in the steps a company admin set
 * (Setup → Approval workflows).
 *
 * Without a workflow for a record nothing changes: it is resolved, verified and closed as before. With one,
 * the sign-off starts by itself when the work is reported done, and only its last step closes the record. The
 * record cannot be changed meanwhile, nor afterwards unless it is reopened. This is checked when a record is
 * saved (see SignedOffInSteps), so it holds for pages, bulk actions, the API and offline sync alike.
 */
class SheqSignOff extends StepApproval
{
    public const MODULE = 'Sheq';

    public const SLUG = 'sheq-sign-off';

    public const REGISTERS = ['incidents' => 'Safety incidents', 'ncrs' => 'Non-conformances (NCRs)', 'inspections' => 'Inspections', 'snags' => 'Snags & defects', 'social' => 'Social & community records'];

    public const LEVELS = ['serious' => 'Serious only (major, high, critical, fatal, urgent)', 'minor' => 'Less serious only'];

    /** The registers and the mobile app use different words; anything not listed here counts as serious. */
    private const MINOR = ['minor', 'moderate', 'low', 'medium', 'normal'];

    /**
     * ready: the work is reported done, sign-off starts. closed: only the last step sets these.
     * done: status after the last step. worker: who did the work, and so does not approve it.
     */
    protected const STATES = [
        SafetyIncident::class => ['register' => 'incidents', 'number' => 'incident_number', 'ready' => ['resolved'], 'closed' => ['closed'], 'done' => 'closed',
            'returned' => 'investigating', 'level' => 'severity', 'worker' => 'investigated_by', 'needs' => ['create_record']],
        Ncr::class => ['register' => 'ncrs', 'number' => 'ncr_number', 'ready' => ['corrective_action', 'verified'], 'closed' => ['verified', 'closed'], 'done' => 'closed',
            'returned' => 'investigating', 'level' => 'severity', 'worker' => 'assigned_to', 'needs' => ['action_ncr', 'verify_ncr']],
        SafetyInspection::class => ['register' => 'inspections', 'number' => 'inspection_number', 'ready' => ['completed'], 'closed' => [], 'done' => 'completed',
            'returned' => 'in_progress', 'level' => null, 'worker' => 'inspector_id', 'needs' => ['create_record']],
        SnagItem::class => ['register' => 'snags', 'number' => 'snag_number', 'ready' => ['resolved', 'verified'], 'closed' => ['verified', 'closed'], 'done' => 'closed',
            'returned' => 'in_progress', 'level' => 'severity', 'worker' => 'assigned_to', 'needs' => ['create_record']],
        SocialRecord::class => ['register' => 'social', 'number' => 'record_number', 'ready' => ['resolved'], 'closed' => ['closed'], 'done' => 'closed',
            'returned' => 'in_progress', 'level' => 'priority', 'worker' => 'assigned_to', 'needs' => ['create_record']],
    ];

    /** Bookkeeping that may change at any time. */
    private const FREE = ['ball_in_court_party_id', 'ball_in_court_user_id', 'ball_in_court_group_id', 'turn_started_at', 'escalated_at', 'escalation_level',
        'locked_at', 'locked_by', 'lock_reason', 'approved_at', 'approved_by', 'deleted_at', 'created_at', 'updated_at'];

    /** Set while a step is being carried out: only then may the status move freely. */
    private static bool $acting = false;

    // ─── Which workflow applies ──────────────────────────────────

    protected function conditions(): array
    {
        return ['level'];
    }

    protected function conditionsFit(array $for, Model $record): bool
    {
        if (empty($for['level'])) {
            return true;
        }
        $column = $this->states($record)['level'];

        return $column !== null && $for['level'] === (in_array(strtolower(trim((string) $record->{$column})), self::MINOR, true) ? 'minor' : 'serious');
    }

    // ─── State ───────────────────────────────────────────────────

    public function inReview(Model $record): bool
    {
        return $record->openReview()->exists();
    }

    /** Closed by the last step, and not reopened since. */
    public function isSignedOff(Model $record): bool
    {
        return $record->getOriginal('status') === $this->states($record)['done'] && $record->reviews()->first()?->status === 'approved';
    }

    /** Whether closing goes step by step: a sign-off is going on, or a workflow applies. */
    public function followsWorkflow(Model $record): bool
    {
        return $this->inReview($record) || $this->workflowFor($record) !== null;
    }

    /**
     * Statuses a person may choose for the record in a form.
     *
     * @param  array<string, string>  $statuses
     * @return array<string, string>
     */
    public function choices(array $statuses, Model $record): array
    {
        return $this->workflowFor($record) ? array_diff_key($statuses, array_flip(array_diff($this->states($record)['closed'], [$record->status]))) : $statuses;
    }

    // ─── Kept by the records themselves ──────────────────────────

    /** Before saving: refuses what would go around the steps. */
    public function guard(Model $record): void
    {
        if (self::$acting) {
            return;
        }
        $states = $this->states($record);
        $changed = array_diff(array_keys($record->getDirty()), self::FREE);

        if ($record->exists && $changed) {
            if ($step = $record->openReview()->first()?->currentStep()) {
                throw new DomainException("{$this->numberOf($record)} is waiting for sign-off (step \"{$step->name}\") and cannot be changed. It has to be returned or taken back first.");
            }
            // Lessons learned are often added after an incident is closed.
            if (array_diff($changed, $record instanceof SafetyIncident ? ['preventive_action'] : []) && $this->isSignedOff($record)) {
                throw new DomainException("{$this->numberOf($record)} has been signed off. Reopen it to change it.");
            }
        }
        if ($record->isDirty('status') && in_array($record->status, $states['closed'], true) && ($workflow = $this->workflowFor($record))) {
            throw new DomainException("This is closed through the workflow \"{$workflow->name}\": report the work as done, and the last step closes it.");
        }
    }

    public function guardDelete(Model $record): void
    {
        $user = Tenancy::currentUser();
        if ($user && ($this->inReview($record) || $this->isSignedOff($record)) && ! $this->runs($user, $record, $this->project($record))) {
            throw new DomainException("{$this->numberOf($record)} is in sign-off or signed off. Only a company admin or the project manager can delete it.");
        }
    }

    /** After saving: the work has just been reported done, so its sign-off starts. */
    public function startWhenReady(Model $record): void
    {
        $moved = $record->wasChanged('status') || ($record->wasRecentlyCreated && ! $record->getChanges());
        if (! self::$acting && $moved && in_array($record->status, $this->states($record)['ready'], true)) {
            $this->start($record, Tenancy::currentUser());
        }
    }

    private function start(Model $record, ?User $user): bool
    {
        return DB::transaction(function () use ($record, $user) {
            // Two people reporting it done at the same moment start one sign-off, not two.
            $record->newQueryWithoutScopes()->lockForUpdate()->find($record->getKey());
            if ($this->inReview($record) || ! $workflow = $this->workflowFor($record)) {
                return false;
            }
            $review = $record->reviews()->create([
                'company_id' => $record->company_id, 'workflow_template_id' => $workflow->id, 'current_step_sequence' => 1, 'status' => 'pending',
                'submitted_by' => $user?->id, 'audit_log' => [], 'steps' => WorkflowInstance::snapshot($workflow),
            ]);
            CdeActivityLog::record($record, 'submitted', "Submitted for sign-off ({$workflow->name})");
            $this->startStep($record, $review);

            return true;
        });
    }

    // ─── Who may act ─────────────────────────────────────────────

    /** For work reported done before there was a workflow; otherwise it starts by itself. */
    public function canSubmit(Model $record, User $user): bool
    {
        return in_array($record->status, $this->states($record)['ready'], true) && $this->mayWorkOn($record, $user)
            && ! $this->inReview($record) && ! $this->isSignedOff($record) && $this->workflowFor($record) !== null;
    }

    public function canWithdraw(Model $record, User $user): bool
    {
        return $this->mayWorkOn($record, $user) && ($review = $record->openReview()->first()) && (int) $review->submitted_by === (int) $user->id;
    }

    public function canReopen(Model $record, User $user): bool
    {
        return ! ($record instanceof Ncr) // a closed NCR is locked and gets a formal revision
            && $this->isSignedOff($record) && $this->runs($user, $record, $this->project($record));
    }

    private function mayWorkOn(Model $record, User $user): bool
    {
        $project = $this->project($record);

        return $project ? collect($this->states($record)['needs'])->contains(fn ($capability) => $this->matrix->allows($user, $project, $capability))
            : $user->can('update', $record);
    }

    protected function mayDecideWithoutSteps(Model $record, User $user, ?CdeProject $project): bool
    {
        return false;
    }

    protected function authors(Model $record, WorkflowInstance $review): array
    {
        return array_map('intval', array_filter([$review->submitted_by, $record->{$this->states($record)['worker']}]));
    }

    /** Whether a step on this project is waiting for this person, so that they may open the SHEQ page for it. */
    public function asks(User $user, CdeProject $project): bool
    {
        return collect(array_keys(self::STATES))->contains(fn ($class) => $this->idsAsked($class, $user, $project) !== []);
    }

    // ─── Acting ──────────────────────────────────────────────────

    public function submit(Model $record, User $user): void
    {
        if (! $this->canSubmit($record, $user) || ! $this->start($record, $user)) {
            throw new DomainException('This cannot be submitted for sign-off by you, or not from its present status.');
        }
    }

    public function withdraw(Model $record, User $user): void
    {
        $this->locked($record, function (Model $record) use ($user) {
            if (! $this->canWithdraw($record, $user)) {
                throw new DomainException('Only the person who submitted this can take it back, while it is waiting for sign-off.');
            }
            $this->cancel($record, $user, 'Taken back');
            $this->move($record, $this->states($record)['returned'], $user, 'withdrawn', 'Taken back from sign-off');
        });
    }

    public function reopen(Model $record, User $user, string $reason): void
    {
        if (trim($reason) === '') {
            throw new DomainException('Say why it is reopened.');
        }
        $this->locked($record, function (Model $record) use ($user, $reason) {
            if (! $this->canReopen($record, $user)) {
                throw new DomainException('Only a company admin or the project manager can reopen a record that was signed off.');
            }
            $this->move($record, $this->states($record)['returned'], $user, 'reopened', "Reopened after sign-off: {$reason}");
        });
    }

    protected function finish(Model $record, User $user, string $text, ?string $note): void
    {
        $by = "Signed off by {$user->name}".($note ? ": {$note}" : '.');
        $more = match ($record::class) {
            Ncr::class => ['verified_by' => $user->id, 'verified_at' => now(), 'closed_at' => now(), 'verification_notes' => $record->verification_notes ?: $by, 'closure_notes' => $record->closure_notes ?: $by],
            SnagItem::class => ['verified_by' => $user->id, 'verified_at' => now(), 'resolved_at' => $record->resolved_at ?? now()],
            SafetyInspection::class => ['completed_date' => $record->completed_date ?? now()],
            SocialRecord::class => ['resolution_date' => $record->resolution_date ?? now()],
            default => [],
        };
        $this->move($record, $this->states($record)['done'], $user, 'approved', $text, $more);
        if ($record instanceof Ncr) {
            $record->approveLinkedDocument($user);
        }
    }

    protected function move(Model $record, string $status, User $user, string $action, string $text, array $more = []): void
    {
        $from = $record->status;
        $before = self::$acting;
        self::$acting = true;
        try {
            $record->update(['status' => $status] + $more);
        } finally {
            self::$acting = $before;
        }
        CdeActivityLog::record($record, $action, $text, ['from' => $from, 'to' => $status]);
    }

    // ─── Parts ───────────────────────────────────────────────────

    public function numberOf(Model $record): string
    {
        return (string) $record->{$this->states($record)['number']};
    }

    /** The project's SHEQ page with the sign-off of this record open. */
    public static function url(Model $record): string
    {
        return $record->cde_project_id
            ? RecordUrl::module((int) $record->cde_project_id, 'module-sheq', self::STATES[$record::class]['register'])
                .'&'.http_build_query(['tableAction' => 'viewSignOff', 'tableActionRecord' => $record->getKey()])
            : RecordUrl::for($record);
    }
}
