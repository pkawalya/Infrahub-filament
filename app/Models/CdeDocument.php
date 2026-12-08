<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LockableAndRevisable;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CdeDocument extends Model
{
    use BelongsToCompany, LockableAndRevisable, LogsActivity, SoftDeletes;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'cde_folder_id',
        'document_number',
        'title',
        'description',
        'discipline',
        'type',
        'status',
        'revision',
        'previous_version_id',
        'version_notes',
        'file_path',
        'file_size',
        'file_type',
        'uploaded_by',
        'is_flagged',
        'due_date',
        'locked_at',
        'locked_by',
        'lock_reason',
        'approved_at',
        'approved_by',
        'revision_number',
    ];

    protected $casts = [
        'is_flagged' => 'boolean',
        'due_date' => 'date',
        'locked_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function getLockingStatuses(): array
    {
        return ['approved', 'published'];
    }

    public function getRevisionTargetStatus(): string
    {
        return 'revision';
    }

    /**
     * Document workflow statuses (ISO 19650 inspired).
     */
    public static array $statuses = [
        'wip' => 'Work in Progress',
        'draft' => 'Draft',
        'under_review' => 'Under Review',
        'approved' => 'Approved',
        'revision' => 'Needs Revision',
        'published' => 'Published',
        'archived' => 'Archived',
    ];

    public static function normalizeStatus(?string $status): string
    {
        return match ($status) {
            'S0' => 'wip',
            'S1', 'S2' => 'draft',
            'S3' => 'under_review',
            'S4', 'S6' => 'approved',
            'S7' => 'published',
            default => $status && array_key_exists($status, static::$statuses) ? $status : 'wip',
        };
    }

    public static function statusLabel(?string $status): string
    {
        $normalized = static::normalizeStatus($status);

        return static::$statuses[$normalized] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function folder()
    {
        return $this->belongsTo(CdeFolder::class, 'cde_folder_id');
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function previousVersion()
    {
        return $this->belongsTo(CdeDocument::class, 'previous_version_id');
    }

    public function nextVersions()
    {
        return $this->hasMany(CdeDocument::class, 'previous_version_id');
    }

    public function shares()
    {
        return $this->hasMany(DocumentShare::class, 'cde_document_id');
    }

    public function activeShares()
    {
        return $this->shares()->where('is_active', true);
    }

    public function rfis()
    {
        return $this->hasMany(Rfi::class, 'cde_document_id');
    }

    public function submittals()
    {
        return $this->hasMany(Submittal::class, 'cde_document_id');
    }

    public function documentSubmissions()
    {
        return $this->hasMany(DocumentSubmission::class, 'cde_document_id');
    }

    public function safetyIncidents()
    {
        return $this->hasMany(SafetyIncident::class, 'cde_document_id');
    }

    public function safetyInspections()
    {
        return $this->hasMany(SafetyInspection::class, 'cde_document_id');
    }

    public function snagItems()
    {
        return $this->hasMany(SnagItem::class, 'cde_document_id');
    }

    public function ncrs()
    {
        return $this->hasMany(Ncr::class, 'cde_document_id');
    }

    public function comments()
    {
        return $this->hasMany(CdeDocumentComment::class, 'cde_document_id')->orderBy('created_at', 'desc');
    }

    public function versions()
    {
        return $this->hasMany(CdeDocumentVersion::class, 'cde_document_id')->orderBy('created_at', 'desc');
    }

    public function activityLogs()
    {
        return $this->morphMany(CdeActivityLog::class, 'loggable')->orderBy('created_at', 'desc');
    }

    public static array $validTransitions = [
        'wip' => ['draft', 'under_review'],
        'draft' => ['under_review'],
        'under_review' => ['approved', 'revision'],
        'revision' => ['under_review'],
        'approved' => ['published', 'archived'],
        'published' => ['archived'],
        'archived' => [],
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
            throw new \InvalidArgumentException(
                "Cannot transition document '{$this->document_number}' from '{$this->status}' to '{$newStatus}'. ".
                'Allowed transitions: '.implode(', ', static::$validTransitions[$this->status] ?? [])
            );
        }

        return $this->update(['status' => $newStatus]);
    }

    public function canBeModifiedBy(?User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isCompanyAdmin()) {
            return true;
        }

        return (int) $this->uploaded_by === (int) $user->id;
    }

    public function formattedSize(): string
    {
        if (! $this->file_size) {
            return '—';
        }
        if ($this->file_size < 1024) {
            return $this->file_size.' B';
        }
        if ($this->file_size < 1048576) {
            return round($this->file_size / 1024, 1).' KB';
        }

        return round($this->file_size / 1048576, 1).' MB';
    }
}
