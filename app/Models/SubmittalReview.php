<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One party's review of one submittal revision. Several parties review in
 * parallel; when all have responded their codes combine into the formal
 * response (the most severe code wins).
 */
class SubmittalReview extends Model
{
    use Concerns\BelongsToCompany;

    /** Standard review codes and the submittal status each one means. */
    public const CODES = [
        'A' => ['label' => 'A — Approved', 'status' => 'approved', 'color' => 'success'],
        'B' => ['label' => 'B — Approved as noted', 'status' => 'approved_as_noted', 'color' => 'info'],
        'C' => ['label' => 'C — Revise & resubmit', 'status' => 'revise_resubmit', 'color' => 'warning'],
        'D' => ['label' => 'D — Rejected', 'status' => 'rejected', 'color' => 'danger'],
    ];

    protected $fillable = [
        'company_id', 'cde_project_id', 'submittal_id', 'project_party_id', 'revision', 'status', 'code',
        'comments', 'attachments', 'due_date', 'requested_by', 'responded_by', 'responded_at',
    ];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'due_date' => 'date', 'responded_at' => 'datetime'];
    }

    public static function codeOptions(): array
    {
        return collect(self::CODES)->map(fn ($c) => $c['label'])->all();
    }

    /** The combined code: the most severe of the responses (D > C > B > A). */
    public static function consolidate(iterable $codes): ?string
    {
        $codes = collect($codes)->filter()->values();

        return $codes->isEmpty() ? null : $codes->sort()->last();
    }

    public function submittal(): BelongsTo
    {
        return $this->belongsTo(Submittal::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(ProjectParty::class, 'project_party_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->due_date && $this->due_date->isPast() && ! $this->due_date->isToday();
    }
}
