<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DrawingPin extends Model
{
    use BelongsToCompany, LogsActivity, SoftDeletes;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'drawing_id',
        'page_number',
        'x_percent',
        'y_percent',
        'pin_type',
        'pinnable_type',
        'pinnable_id',
        'title',
        'notes',
        'status',
        'created_by',
    ];

    protected $casts = [
        'page_number' => 'integer',
        'x_percent' => 'decimal:2',
        'y_percent' => 'decimal:2',
    ];

    public static array $types = [
        'rfi' => 'RFI',
        'ncr' => 'NCR',
        'snag' => 'Snag',
        'note' => 'Note',
    ];

    public static array $statuses = [
        'open' => 'Open',
        'resolved' => 'Resolved',
    ];

    /** @var array<string, class-string<Model>> */
    public static array $pinnableModels = [
        'rfi' => Rfi::class,
        'ncr' => Ncr::class,
        'snag' => SnagItem::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $pin): void {
            $pin->x_percent = static::clampPercent((float) $pin->x_percent);
            $pin->y_percent = static::clampPercent((float) $pin->y_percent);
            $pin->page_number = max(1, (int) ($pin->page_number ?: 1));

            if (blank($pin->pin_type) || ! array_key_exists($pin->pin_type, static::$types)) {
                $pin->pin_type = 'note';
            }

            if (blank($pin->status) || ! array_key_exists($pin->status, static::$statuses)) {
                $pin->status = 'open';
            }

            if ($pin->drawing_id && (empty($pin->company_id) || empty($pin->cde_project_id))) {
                $drawing = Drawing::withoutGlobalScopes()->find($pin->drawing_id);
                if ($drawing) {
                    $pin->company_id = $pin->company_id ?: $drawing->company_id;
                    $pin->cde_project_id = $pin->cde_project_id ?: $drawing->cde_project_id;
                }
            }

            if (! $pin->exists && empty($pin->created_by) && auth()->check()) {
                $pin->created_by = auth()->id();
            }
        });
    }

    public static function clampPercent(float $value): float
    {
        return round(max(0.0, min(100.0, $value)), 2);
    }

    public function drawing(): BelongsTo
    {
        return $this->belongsTo(Drawing::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pinnable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isResolved(): bool
    {
        return $this->status === 'resolved';
    }

    public function resolve(): bool
    {
        return $this->update(['status' => 'resolved']);
    }

    public function reopen(): bool
    {
        return $this->update(['status' => 'open']);
    }

    public function linkedLabel(): ?string
    {
        $linked = $this->pinnable;

        if (! $linked) {
            return null;
        }

        return match (true) {
            $linked instanceof Rfi => trim(($linked->rfi_number ? "{$linked->rfi_number} — " : '').($linked->subject ?? 'RFI')),
            $linked instanceof Ncr => trim(($linked->ncr_number ? "{$linked->ncr_number} — " : '').($linked->title ?? 'NCR')),
            $linked instanceof SnagItem => trim(($linked->snag_number ? "{$linked->snag_number} — " : '').($linked->title ?? 'Snag')),
            default => class_basename($linked).' #'.$linked->getKey(),
        };
    }
}
