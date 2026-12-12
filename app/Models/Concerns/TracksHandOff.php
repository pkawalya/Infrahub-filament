<?php

namespace App\Models\Concerns;

use App\Models\ProjectParty;
use App\Models\User;
use App\Services\HandOff\HandOffTracker;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks whose turn it is (ball-in-court) and contract deadline escalation.
 */
trait TracksHandOff
{
    public static function bootTracksHandOff(): void
    {
        static::creating(function ($model) {
            app(HandOffTracker::class)->prepareOnCreating($model);
        });

        static::updating(function ($model) {
            if ($model->isDirty('status') || $model->isDirty('assigned_to') || $model->isDirty('reviewer_id')) {
                app(HandOffTracker::class)->prepareOnUpdating($model);
            }
        });

        // Hand-off history (turnaround register) and "waiting on you" emails.
        static::saved(function ($model) {
            if ($model->wasRecentlyCreated || $model->wasChanged(['ball_in_court_party_id', 'ball_in_court_user_id', 'ball_in_court_group_id', 'turn_started_at', 'status'])) {
                app(\App\Services\Collaboration\TurnLog::class)->sync($model);
            }
        });
    }

    /** Every turn this record has been with a party, group or person. */
    public function handOffTurns(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\HandOffTurn::class, 'turnable')->orderBy('started_at');
    }

    /** Discussion thread (RFIs and submittals). */
    public function messages(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\RecordMessage::class, 'messageable')->orderBy('created_at');
    }

    public function ballInCourtParty(): BelongsTo
    {
        return $this->belongsTo(ProjectParty::class, 'ball_in_court_party_id');
    }

    public function ballInCourtGroup(): BelongsTo
    {
        return $this->belongsTo(\App\Models\ProjectGroup::class, 'ball_in_court_group_id');
    }

    public function ballInCourtUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ball_in_court_user_id');
    }

    public function handOffDueDate(): ?Carbon
    {
        $date = $this->determination_due_date ?? $this->due_date ?? null;

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    public function handOffDaysRemaining(): ?int
    {
        $due = $this->handOffDueDate();
        if (! $due || (! $this->ball_in_court_party_id && ! $this->ball_in_court_group_id)) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($due, false);
    }

    public function handOffBadgeLabel(): string
    {
        if (! $this->ball_in_court_party_id && ! $this->ball_in_court_user_id) {
            return 'Closed';
        }

        $actor = $this->ballInCourtGroup?->name
            ?? $this->ballInCourtParty?->name
            ?? $this->ballInCourtUser?->name
            ?? 'Assigned';

        $days = $this->handOffDaysRemaining();
        if ($days === null) {
            return $actor;
        }
        if ($days < 0) {
            return "{$actor} · ".abs($days).'d overdue';
        }
        if ($days === 0) {
            return "{$actor} · Due today";
        }

        return "{$actor} · {$days}d left";
    }

    public function handOffBadgeColor(): string
    {
        if (! $this->ball_in_court_party_id && ! $this->ball_in_court_user_id) {
            return 'gray';
        }

        $days = $this->handOffDaysRemaining();
        if ($days === null) {
            return 'info';
        }
        if ($days < 0) {
            return 'danger';
        }
        if ($days <= 2) {
            return 'warning';
        }

        return 'info';
    }
}
