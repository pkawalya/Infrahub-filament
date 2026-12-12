<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A message in an RFI's or submittal's discussion thread, with optional attachments. */
class RecordMessage extends Model
{
    use Concerns\BelongsToCompany;

    public const KINDS = ['comment' => 'Comment', 'response' => 'Response', 'review' => 'Review', 'system' => 'Update'];

    protected $fillable = [
        'company_id', 'cde_project_id', 'messageable_type', 'messageable_id',
        'user_id', 'project_party_id', 'kind', 'body', 'attachments',
    ];

    protected function casts(): array
    {
        return ['attachments' => 'array'];
    }

    public function messageable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(ProjectParty::class, 'project_party_id');
    }

    /** Attachments may only live in the project's own record-files folder (upload state is client-controlled). */
    public static function isAllowedPath(mixed $path, CdeProject $project): bool
    {
        return is_string($path)
            && str_starts_with($path, \App\Support\StoragePath::project($project).'/record-files/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }
}
