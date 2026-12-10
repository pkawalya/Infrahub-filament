<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * A named team inside a project ("Design review panel", "QA team"). People
 * can be in several groups alongside their party. A group can carry extra
 * permissions (added to its members' party permissions), be chosen as "who
 * acts next" in review routing, and approve approval-chain steps that name
 * it (matched by group name on the record's project).
 */
class ProjectGroup extends Model
{
    use Concerns\BelongsToCompany;
    use Concerns\InheritsCompanyFromParent;

    protected static array $companyParents = ['project'];

    protected $fillable = ['company_id', 'cde_project_id', 'name', 'description', 'lead_user_id', 'capabilities'];

    protected function casts(): array
    {
        return ['capabilities' => 'array'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_group_user')->withTimestamps();
    }

    /** Who acts for the group: its lead, else its first member. */
    public function actingUserId(): ?int
    {
        return $this->lead_user_id
            ?? DB::table('project_group_user')->where('project_group_id', $this->id)->orderBy('id')->value('user_id');
    }

    /** Ids of the groups a user belongs to (or leads) on a project. */
    public static function idsFor(int $projectId, int $userId): array
    {
        return static::withoutGlobalScopes()->where('cde_project_id', $projectId)
            ->where(fn ($q) => $q->where('lead_user_id', $userId)
                ->orWhereIn('id', DB::table('project_group_user')->where('user_id', $userId)->select('project_group_id')))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Group names used across the company's projects (for approval-chain steps). */
    public static function namesInCompany(?int $companyId): array
    {
        return static::withoutGlobalScopes()->where('company_id', $companyId)
            ->distinct()->orderBy('name')->pluck('name')->all();
    }
}
