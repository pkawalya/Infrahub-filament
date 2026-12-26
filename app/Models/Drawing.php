<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHashedRouteKey;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Drawing extends Model
{
    use BelongsToCompany, Concerns\ReviewedInSteps, HasHashedRouteKey, LogsActivity, SoftDeletes;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'drawing_number',
        'title',
        'description',
        'discipline',
        'drawing_type',
        'current_revision',
        'status',
        'scale',
        'sheet_size',
        'suitability_code',
        'originator',
        'zone',
        'level',
        'drawn_by',
        'checked_by',
        'approved_by',
        'drawn_date',
        'checked_date',
        'approved_date',
        'tags',
        'notes',
    ];

    protected $casts = [
        'drawn_date' => 'date',
        'checked_date' => 'date',
        'approved_date' => 'date',
        'tags' => 'array',
    ];

    public static array $disciplines = [
        'architectural' => 'Architectural',
        'structural' => 'Structural',
        'mechanical' => 'Mechanical',
        'electrical' => 'Electrical',
        'civil' => 'Civil',
        'plumbing' => 'Plumbing',
        'landscape' => 'Landscape',
        'fire' => 'Fire Protection',
    ];

    public static array $drawingTypes = [
        'plan' => 'Plan',
        'elevation' => 'Elevation',
        'section' => 'Section',
        'detail' => 'Detail',
        'schedule' => 'Schedule',
        'diagram' => 'Diagram',
        'as_built' => 'As-Built',
    ];

    public static array $statuses = [
        'wip' => 'Work in Progress',
        'for_review' => 'For Review',
        'approved' => 'Approved',
        'ifc' => 'Issued for Construction',
        'as_built' => 'As-Built',
        'superseded' => 'Superseded',
    ];

    public static function workflowLabel(): string
    {
        return 'ISO 19650 — Drawing Lifecycle';
    }

    public static function statusFlow(): array
    {
        return ['wip', 'for_review', 'approved', 'ifc', 'as_built', 'superseded'];
    }

    public static array $validTransitions = [
        'wip' => ['for_review'],
        'for_review' => ['approved', 'wip'],
        'approved' => ['ifc', 'for_review'],
        'ifc' => ['as_built', 'superseded'],
        'as_built' => ['superseded'],
        'superseded' => [],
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
                "Cannot transition drawing '{$this->drawing_number}' from '{$this->status}' to '{$newStatus}'. ".
                'Allowed transitions: '.implode(', ', $allowed)
            );
        }

        $fromStatus = $this->status;
        // The approval names whoever pressed Approve; it goes when the drawing is reopened.
        $signOff = match (true) {
            $newStatus === $fromStatus => [],
            $newStatus === 'approved' => ['approved_by' => auth()->id(), 'approved_date' => now()],
            in_array($newStatus, ['wip', 'for_review'], true) => ['approved_by' => null, 'approved_date' => null],
            default => [],
        };
        $result = $this->update(['status' => $newStatus] + $signOff);

        if ($result) {
            CdeActivityLog::record(
                $this,
                'status_changed',
                "Drawing '{$this->drawing_number}' status changed from '{$fromStatus}' to '{$newStatus}'",
                ['from' => $fromStatus, 'to' => $newStatus],
            );
        }

        return $result;
    }

    /** Approved or later: what people build from. */
    public function isReleased(): bool
    {
        return in_array($this->status, ['approved', 'ifc', 'as_built', 'superseded'], true);
    }

    /** A new revision has not been reviewed, so the drawing starts again as work in progress. */
    public function addRevision(array $data): void
    {
        DB::transaction(function () use ($data) {
            $this->revisions()->where('status', 'current')->update(['status' => 'superseded']);
            $this->revisions()->create([
                'revision_code' => $data['revision_code'],
                'revision_description' => $data['revision_description'] ?? null,
                'file_path' => $data['file'] ?? null,
                'status' => 'current',
                'revision_date' => now(),
                'revised_by' => auth()->id(),
            ]);

            app(\App\Services\Documents\DocumentReview::class)->cancel($this, auth()->user(), 'New revision '.$data['revision_code']);
            $from = $this->status;
            $this->update(['current_revision' => $data['revision_code'], 'status' => 'wip',
                'checked_by' => null, 'checked_date' => null, 'approved_by' => null, 'approved_date' => null]);

            if ($from !== 'wip') {
                CdeActivityLog::record($this, 'status_changed',
                    "Drawing '{$this->drawing_number}' status changed from '{$from}' to 'wip' by new revision '{$data['revision_code']}'",
                    ['from' => $from, 'to' => 'wip']);
            }
        });
    }

    public static array $suitabilityCodes = [
        'S0' => 'S0 - Work in Progress',
        'S1' => 'S1 - For Coordination',
        'S2' => 'S2 - For Information',
        'S3' => 'S3 - For Review/Comment',
        'S4' => 'S4 - For Stage Approval',
    ];

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function drawnByUser()
    {
        return $this->belongsTo(User::class, 'drawn_by');
    }

    public function checkedByUser()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function approvedByUser()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function revisions()
    {
        return $this->hasMany(DrawingRevision::class)->orderByDesc('revision_date');
    }

    public function latestRevision()
    {
        return $this->hasOne(DrawingRevision::class)->where('status', 'current');
    }

    public function pins()
    {
        return $this->hasMany(DrawingPin::class)->orderBy('id');
    }
}
