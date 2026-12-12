<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One turn a party, group or person held a record (RFI, submittal, review…):
 * from when it reached them until they passed it on. The turnaround register
 * is built from these.
 */
class HandOffTurn extends Model
{
    use Concerns\BelongsToCompany;

    protected $fillable = [
        'company_id', 'cde_project_id', 'turnable_type', 'turnable_id', 'record_type',
        'project_party_id', 'project_group_id', 'user_id', 'status', 'started_at', 'due_date', 'ended_at',
    ];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime', 'due_date' => 'date'];
    }

    public function turnable(): MorphTo
    {
        return $this->morphTo();
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(ProjectParty::class, 'project_party_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ProjectGroup::class, 'project_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Days held (to now while still open). */
    public function daysHeld(): float
    {
        return round($this->started_at->diffInHours($this->ended_at ?? now()) / 24, 1);
    }
}
