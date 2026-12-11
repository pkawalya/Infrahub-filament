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

    /**
     * Group membership only counts while the person is on the project: someone
     * removed from the project loses the group's permissions, routed work and
     * approvals at once, whatever path removed them.
     */
    protected static function onProject(int $projectId): \Illuminate\Database\Query\Builder
    {
        return DB::table('cde_project_members')->where('cde_project_id', $projectId)->select('user_id');
    }

    /** Current members (and lead) who are still on the project. @return list<int> */
    public function currentMemberIds(): array
    {
        return DB::table('project_group_user')->where('project_group_id', $this->id)
            ->whereIn('user_id', static::onProject($this->cde_project_id))->orderBy('id')->pluck('user_id')
            ->prepend($this->currentLeadId())->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** The lead, if still on the project. */
    public function currentLeadId(): ?int
    {
        return $this->lead_user_id && static::onProject($this->cde_project_id)->where('user_id', $this->lead_user_id)->exists()
            ? (int) $this->lead_user_id : null;
    }

    /** Who acts for the group: its lead, else its first member — only people still on the project. */
    public function actingUserId(): ?int
    {
        return $this->currentMemberIds()[0] ?? null;
    }

    /** Ids of the groups a user belongs to (or leads) on a project — none once they are off the project. */
    public static function idsFor(int $projectId, int $userId): array
    {
        if (! static::onProject($projectId)->where('user_id', $userId)->exists()) {
            return [];
        }

        return static::withoutGlobalScopes()->where('cde_project_id', $projectId)
            ->where(fn ($q) => $q->where('lead_user_id', $userId)
                ->orWhereIn('id', DB::table('project_group_user')->where('user_id', $userId)->select('project_group_id')))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Someone left these projects: drop them from the projects' groups and as lead. */
    public static function forgetUser(int $userId, array $projectIds): void
    {
        if (! $projectIds) {
            return;
        }

        $groupIds = static::withoutGlobalScopes()->whereIn('cde_project_id', $projectIds)->pluck('id');
        DB::table('project_group_user')->where('user_id', $userId)->whereIn('project_group_id', $groupIds)->delete();
        static::withoutGlobalScopes()->whereIn('id', $groupIds)->where('lead_user_id', $userId)->update(['lead_user_id' => null]);
    }

    /** Group names used across the company's projects (for approval-chain steps). */
    public static function namesInCompany(?int $companyId): array
    {
        return static::withoutGlobalScopes()->where('company_id', $companyId)
            ->distinct()->orderBy('name')->pluck('name')->all();
    }
}
