<?php

namespace App\Services\Collaboration;

use App\Models\HandOffTurn;
use App\Services\HandOff\HandOffTracker;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the hand-off history: one row per turn a party / group / person held
 * a record. Called after a record that tracks whose turn it is is saved, and
 * by parallel submittal reviews. A new turn also tells the people who must act.
 */
class TurnLog
{
    public function __construct(protected ActionNotifier $notifier) {}

    /** After an RFI / submittal / NCR / variation / claim is saved. */
    public function sync(Model $record): void
    {
        $projectId = $record->cde_project_id ?? null;
        $type = array_search($record::class, HandOffTracker::HANDOFF_MODELS, true);
        if (! $projectId || $type === false) {
            return;
        }

        $holder = [
            'project_party_id' => $record->ball_in_court_party_id ? (int) $record->ball_in_court_party_id : null,
            'project_group_id' => $record->ball_in_court_group_id ? (int) $record->ball_in_court_group_id : null,
            'user_id' => $record->ball_in_court_user_id ? (int) $record->ball_in_court_user_id : null,
        ];
        $open = $this->openTurn($record);

        if ($open && $this->sameHolder($open, $holder) && ! $record->wasChanged('turn_started_at')) {
            if ($open->status !== $record->status) {
                $open->update(['status' => $record->status]);
            }

            return;
        }

        $open?->update(['ended_at' => now()]);

        if (! array_filter($holder)) {
            return; // nobody's turn: closed, approved, …
        }

        $turn = HandOffTurn::create($holder + [
            'company_id' => $record->company_id,
            'cde_project_id' => $projectId,
            'turnable_type' => $record::class,
            'turnable_id' => $record->getKey(),
            'record_type' => $type,
            'status' => $record->status,
            'started_at' => now(),
            'due_date' => method_exists($record, 'handOffDueDate') ? $record->handOffDueDate()?->toDateString() : null,
        ]);

        $this->notifier->turnStarted($record, $turn);
    }

    /** Start a turn directly (parallel reviews). */
    public function start(Model $turnable, string $type, int $companyId, int $projectId, ?int $partyId, ?string $dueDate, ?string $status = null): HandOffTurn
    {
        return HandOffTurn::create([
            'company_id' => $companyId,
            'cde_project_id' => $projectId,
            'turnable_type' => $turnable::class,
            'turnable_id' => $turnable->getKey(),
            'record_type' => $type,
            'project_party_id' => $partyId,
            'status' => $status,
            'started_at' => now(),
            'due_date' => $dueDate,
        ]);
    }

    /** End whatever turn is open on this record. */
    public function close(Model $turnable): void
    {
        HandOffTurn::withoutGlobalScopes()
            ->where('turnable_type', $turnable::class)->where('turnable_id', $turnable->getKey())
            ->whereNull('ended_at')->update(['ended_at' => now(), 'updated_at' => now()]);
    }

    protected function openTurn(Model $record): ?HandOffTurn
    {
        return HandOffTurn::withoutGlobalScopes()
            ->where('turnable_type', $record::class)->where('turnable_id', $record->getKey())
            ->whereNull('ended_at')->latest('id')->first();
    }

    protected function sameHolder(HandOffTurn $turn, array $holder): bool
    {
        foreach ($holder as $key => $value) {
            if ((int) $turn->{$key} !== (int) $value) {
                return false;
            }
        }

        return true;
    }
}
