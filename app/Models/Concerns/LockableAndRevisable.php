<?php

namespace App\Models\Concerns;

use App\Models\CdeActivityLog;
use App\Models\RecordRevision;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * ISO 9001 & ISO 19650 record locking with formal revisions and mandatory reasons.
 *
 * When a record transitions into an approved/closed status, it is automatically
 * locked against direct edits or deletion. Modifying a locked record requires
 * calling revise($reason), which snapshots the approved state into
 * record_revisions, bumps the revision counter, and unlocks for re-review.
 */
trait LockableAndRevisable
{
    protected static bool $bypassLockGuard = false;

    public static function bootLockableAndRevisable(): void
    {
        static::updating(function ($model) {
            if (static::$bypassLockGuard) {
                return;
            }

            if ($model->getOriginal('locked_at') !== null) {
                throw new \DomainException('This approved record is locked for audit integrity. Create a formal revision with a reason to modify it.');
            }
        });

        static::deleting(function ($model) {
            if (static::$bypassLockGuard) {
                return;
            }

            if ($model->isLocked()) {
                throw new \DomainException('Locked approved records cannot be deleted.');
            }
        });

        static::saved(function ($model) {
            if (static::$bypassLockGuard) {
                return;
            }

            $status = $model->status ?? null;
            if ($status && in_array($status, $model->getLockingStatuses(), true) && ! $model->isLocked()) {
                $model->lock("Approved ({$status}) — locked per ISO 9001 / ISO 19650");
            }
        });
    }

    /** Run a sanctioned change (e.g. approved → published / archived) on locked records. */
    public static function withoutLockGuard(callable $callback): mixed
    {
        $previous = static::$bypassLockGuard;
        static::$bypassLockGuard = true;
        try {
            return $callback();
        } finally {
            static::$bypassLockGuard = $previous;
        }
    }

    /** Override in model to specify which statuses trigger automatic locking. */
    public function getLockingStatuses(): array
    {
        return ['approved'];
    }

    /** Override in model to specify what status a revised record returns to. */
    public function getRevisionTargetStatus(): string
    {
        return 'draft';
    }

    public function getRevisionLabel(): string
    {
        if (isset($this->revision) && $this->revision !== '') {
            return (string) $this->revision;
        }
        if (isset($this->current_revision) && $this->current_revision !== '') {
            return (string) $this->current_revision;
        }

        return 'Rev '.($this->revision_number ?? 1);
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(RecordRevision::class, 'revisable')->orderByDesc('revised_at');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function lock(string $reason = 'Approved — locked for audit integrity', ?int $userId = null): static
    {
        $actorId = $userId ?? Tenancy::currentUser()?->id;

        static::$bypassLockGuard = true;
        try {
            $updates = [
                'locked_at' => now(),
                'locked_by' => $actorId,
                'lock_reason' => $reason,
            ];
            if ($this->approved_at === null) {
                $updates['approved_at'] = now();
            }
            if ($this->approved_by === null && $actorId !== null) {
                $updates['approved_by'] = $actorId;
            }
            $this->forceFill($updates)->saveQuietly();
        } finally {
            static::$bypassLockGuard = false;
        }

        return $this;
    }

    public function revise(string $reason, ?int $userId = null, ?string $newStatus = null): RecordRevision
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new \InvalidArgumentException('A revision reason is required (ISO 9001 / ISO 19650).');
        }

        $actorId = $userId ?? Tenancy::currentUser()?->id;
        $currentLabel = $this->getRevisionLabel();

        $revision = RecordRevision::create([
            'company_id' => $this->company_id ?? null,
            'cde_project_id' => $this->cde_project_id ?? null,
            'revisable_type' => static::class,
            'revisable_id' => $this->getKey(),
            'revision_label' => $currentLabel,
            'reason' => $trimmed,
            'snapshot' => $this->attributesToArray(),
            'revised_by' => $actorId,
            'revised_at' => now(),
        ]);

        static::$bypassLockGuard = true;
        try {
            $nextNumber = ((int) ($this->revision_number ?? 1)) + 1;
            $updates = [
                'locked_at' => null,
                'locked_by' => null,
                'lock_reason' => null,
                'revision_number' => $nextNumber,
                'status' => $newStatus ?? $this->getRevisionTargetStatus(),
            ];

            if (array_key_exists('current_revision', $this->getAttributes())) {
                $updates['current_revision'] = (string) ((int) $this->current_revision + 1);
            }
            if (array_key_exists('revision', $this->getAttributes())) {
                $updates['revision'] = $this->bumpStringRevision((string) $this->revision);
            }

            $this->forceFill($updates)->saveQuietly();
        } finally {
            static::$bypassLockGuard = false;
        }

        if (class_exists(CdeActivityLog::class) && method_exists(CdeActivityLog::class, 'record')) {
            CdeActivityLog::record(
                $this,
                'revised',
                "Created revision from {$currentLabel}: {$trimmed}"
            );
        }

        return $revision;
    }

    protected function bumpStringRevision(string $rev): string
    {
        if (preg_match('/^([A-Za-z]+?)(\d+)$/', $rev, $m)) {
            $num = (int) $m[2] + 1;

            return $m[1].str_pad((string) $num, strlen($m[2]), '0', STR_PAD_LEFT);
        }
        if (preg_match('/^[A-Z]$/', $rev)) {
            return $rev === 'Z' ? 'AA' : chr(ord($rev) + 1);
        }

        return (string) ((int) $rev + 1);
    }
}
