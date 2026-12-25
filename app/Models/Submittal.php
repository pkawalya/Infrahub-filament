<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LockableAndRevisable;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\TracksHandOff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Submittal extends Model
{
    use BelongsToCompany, Concerns\VisibleToParty, LockableAndRevisable, LogsActivity, SoftDeletes;
    use TracksHandOff {
        TracksHandOff::handOffBadgeLabel as traitHandOffBadgeLabel;
        TracksHandOff::handOffBadgeColor as traitHandOffBadgeColor;
    }

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'cde_document_id',
        'submittal_number',
        'title',
        'description',
        'type',
        'status',
        'current_revision',
        'submitted_by',
        'reviewer_id',
        'due_date',
        'reviewed_at',
        'review_comments',
        'review_code',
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
        'reviewed_at' => 'datetime',
        'turn_started_at' => 'datetime',
        'escalated_at' => 'datetime',
        'locked_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function getLockingStatuses(): array
    {
        return ['approved', 'approved_as_noted'];
    }

    public function getRevisionTargetStatus(): string
    {
        return 'pending';
    }

    public static array $statuses = [
        'pending' => 'Pending',
        'under_review' => 'Under Review',
        'approved' => 'Approved',
        'approved_as_noted' => 'Approved as Noted',
        'revise_resubmit' => 'Revise & Resubmit',
        'rejected' => 'Rejected',
    ];

    public static array $validTransitions = [
        'pending' => ['under_review'],
        'under_review' => ['approved', 'approved_as_noted', 'revise_resubmit', 'rejected'],
        'approved' => [],
        'approved_as_noted' => [],
        'revise_resubmit' => ['under_review'],
        'rejected' => ['under_review'],
    ];

    public function canTransitionTo(string $newStatus): bool
    {
        if ($this->status === $newStatus) {
            return true;
        }

        $allowed = static::$validTransitions[$this->status] ?? [];

        return in_array($newStatus, $allowed, true);
    }

    public function transitionTo(string $newStatus): bool
    {
        if (! $this->canTransitionTo($newStatus)) {
            $allowed = static::$validTransitions[$this->status] ?? [];
            throw new \InvalidArgumentException(
                "Cannot transition submittal '{$this->submittal_number}' from '{$this->status}' to '{$newStatus}'. ".
                'Allowed transitions: '.implode(', ', $allowed)
            );
        }

        $fromStatus = $this->status;
        $result = $this->update(['status' => $newStatus]);

        if ($result) {
            CdeActivityLog::record(
                $this,
                'status_changed',
                "Submittal '{$this->submittal_number}' status changed from '{$fromStatus}' to '{$newStatus}'",
                ['from' => $fromStatus, 'to' => $newStatus],
            );
        }

        return $result;
    }

    public static array $types = [
        'shop_drawing' => 'Shop Drawing',
        'product_data' => 'Product Data',
        'sample' => 'Sample',
        'design_data' => 'Design Data',
        'test_report' => 'Test Report',
        'certificate' => 'Certificate',
        'o_and_m_manual' => 'O&M Manual',
        'other' => 'Other',
    ];

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** Parties still reviewing in the current parallel round (names). Lists pre-load these. */
    public function pendingReviewParties(): array
    {
        if ($this->status !== 'under_review' || $this->ball_in_court_party_id || $this->ball_in_court_user_id) {
            return [];
        }
        if (! $this->relationLoaded('pendingReviews')) {
            $this->load('pendingReviews.party:id,name');
        }

        return $this->pendingReviews->map(fn ($r) => $r->party?->name)->filter()->values()->all();
    }

    public function pendingReviews()
    {
        return $this->hasMany(SubmittalReview::class)->where('status', 'pending')->orderBy('id');
    }

    /** "Whose turn": in a parallel review the reviewing parties hold it. */
    public function handOffBadgeLabel(): string
    {
        if ($parties = $this->pendingReviewParties()) {
            return (count($parties) === 1 ? $parties[0] : count($parties).' parties').' reviewing';
        }

        return $this->traitHandOffBadgeLabel();
    }

    public function handOffBadgeColor(): string
    {
        return $this->pendingReviewParties() ? 'info' : $this->traitHandOffBadgeColor();
    }

    /** Parallel reviews by party, all rounds. */
    public function reviews()
    {
        return $this->hasMany(SubmittalReview::class)->orderBy('id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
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
        $query->whereIn('submitted_by', $who['users'])
            ->orWhereIn('reviewer_id', $who['users'])
            ->orWhereIn('ball_in_court_user_id', $who['users'])
            ->orWhereIn('ball_in_court_party_id', $who['parties'])
            ->orWhereIn($query->qualifyColumn('id'), \DB::table('submittal_reviews')->whereIn('project_party_id', $who['parties'])->select('submittal_id'));
    }
}
