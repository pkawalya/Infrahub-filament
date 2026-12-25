<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasWorkflow;
use App\Models\Concerns\LockableAndRevisable;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\TracksHandOff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rfi extends Model
{
    use BelongsToCompany, Concerns\VisibleToParty, HasWorkflow, LockableAndRevisable, LogsActivity, SoftDeletes, TracksHandOff;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'cde_document_id',
        'rfi_number',
        'subject',
        'question',
        'answer',
        'status',
        'priority',
        'due_date',
        'cost_impact',
        'schedule_impact',
        'raised_by',
        'assigned_to',
        'answered_at',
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

    protected $casts = [
        'due_date' => 'date',
        'answered_at' => 'datetime',
        'turn_started_at' => 'datetime',
        'escalated_at' => 'datetime',
        'locked_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function getLockingStatuses(): array
    {
        return ['answered', 'closed'];
    }

    public function getRevisionTargetStatus(): string
    {
        return 'open';
    }

    public static array $statuses = [
        'draft' => 'Draft',
        'open' => 'Open',
        'under_review' => 'Under Review',
        'answered' => 'Answered',
        'closed' => 'Closed',
        'void' => 'Void',
    ];

    public static array $priorities = [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'urgent' => 'Urgent',
    ];

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function raisedBy()
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function document()
    {
        return $this->belongsTo(CdeDocument::class, 'cde_document_id');
    }

    public static function visibilityPermission(): string
    {
        return 'see_rfis';
    }

    public static function whereTheirs($query, array $who): void
    {
        $query->whereIn('raised_by', $who['users'])
            ->orWhereIn('assigned_to', $who['users'])
            ->orWhereIn('ball_in_court_user_id', $who['users'])
            ->orWhereIn('ball_in_court_party_id', $who['parties']);
    }
}
