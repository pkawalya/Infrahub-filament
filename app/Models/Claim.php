<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LockableAndRevisable;
use App\Models\Concerns\TracksHandOff;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Claim extends Model
{
    use BelongsToCompany, Concerns\HidesDrafts, HasFactory, LockableAndRevisable, SoftDeletes, TracksHandOff;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'contract_id',
        'claim_number',
        'title',
        'description',
        'status',
        'notice_date',
        'due_date',
        'determination_due_date',
        'claimed_amount',
        'approved_amount',
        'submitted_by',
        'submitted_at',
        'determined_at',
        'determined_by',
        'determination_notes',
        'ball_in_court_party_id',
        'ball_in_court_user_id',
        'ball_in_court_group_id',
        'turn_started_at',
        'escalated_at',
        'escalation_level',
        'locked_at',
        'locked_by',
        'lock_reason',
        'approved_at',
        'approved_by',
        'revision_number',
    ];

    protected function casts(): array
    {
        return [
            'notice_date' => 'date',
            'due_date' => 'date',
            'determination_due_date' => 'date',
            'claimed_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'determined_at' => 'datetime',
            'turn_started_at' => 'datetime',
            'escalated_at' => 'datetime',
            'locked_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public static array $statuses = [
        'draft' => 'Notice Draft',
        'submitted' => 'Notice Submitted',
        'under_review' => 'Under Determination',
        'determined' => 'Determined',
        'settled' => 'Settled',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
    ];

    public function getLockingStatuses(): array
    {
        return ['determined', 'settled'];
    }

    public function getRevisionTargetStatus(): string
    {
        return 'draft';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function determiner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'determined_by');
    }

    public static function draftedBy(): string
    {
        return 'submitted_by';
    }
}
