<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One company backup archive (or a failed attempt at one).
 * Tenant-scoped: company admins only ever see their own company's rows.
 */
class CompanyBackup extends Model
{
    use BelongsToCompany;

    public const TYPE_MANUAL = 'manual';

    public const TYPE_SCHEDULED = 'scheduled';

    public const TYPE_PRE_RESTORE = 'pre_restore';

    public const TYPE_UPLOADED = 'uploaded';

    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_RESTORING = 'restoring';

    public const STATUS_RESTORED = 'restored';

    protected $fillable = [
        'company_id', 'type', 'status', 'disk', 'path', 'size_bytes',
        'tables_count', 'rows_count', 'files_count', 'summary', 'error', 'note',
        'created_by', 'completed_at', 'restored_at', 'restored_by',
    ];

    protected $casts = [
        'summary' => 'array',
        'completed_at' => 'datetime',
        'restored_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /** Archive exists and can be downloaded / restored. */
    public function isUsable(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_RESTORED], true)
            && $this->path
            && Storage::disk($this->disk)->exists($this->path);
    }

    public function downloadName(): string
    {
        $slug = str($this->company?->name ?? 'company')->slug();

        return "infrahub-backup-{$slug}-{$this->created_at->format('Y-m-d-His')}.zip";
    }

    public function deleteArchive(): void
    {
        if ($this->disk && $this->path) {
            Storage::disk($this->disk)->delete($this->path);
        }
    }
}
