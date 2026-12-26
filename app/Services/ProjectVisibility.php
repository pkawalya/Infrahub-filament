<?php

namespace App\Services;

use App\Models\CdeProject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Which project records a person gets to see.
 *
 *  - A project is open to its members. People with the "External" access level
 *    must also be linked to an organisation on it.
 *  - Inside a project, the "who can see" part of the responsibility matrix says
 *    which kinds of record their party sees in full. Of the other kinds they
 *    see only what is theirs: raised by, assigned to or sent to their party.
 *
 * Applied as a global scope (Models\Concerns\VisibleToParty), so lists, counts,
 * exports, search and the API all follow the same rule. Code that has to work
 * on every row (roll-ups, numbering) uses withoutGlobalScope('visibility').
 */
class ProjectVisibility
{
    /** Project role of someone invited without an organisation: on the list, no access yet. */
    public const PENDING = 'pending';

    /** @var \WeakMap<object, array<string, mixed>>|null */
    private static ?\WeakMap $memo = null;

    // ─── Projects ───────────────────────────────────────────────────

    /** Only the projects this person may open as a member or project manager. */
    public static function openTo($query, User $user, string $table = 'cde_projects')
    {
        return $query->where(function ($q) use ($user, $table) {
            $q->whereExists(fn ($m) => $m->from('cde_project_members as vm')
                ->whereColumn('vm.cde_project_id', $table.'.id')
                ->where('vm.user_id', $user->id)
                ->where(fn ($w) => $w->whereNotNull('vm.project_party_id')
                    ->when(! $user->isExternal(), fn ($w) => $w->orWhere('vm.role', '!=', self::PENDING))));

            if (! $user->isExternal()) {
                $q->orWhere($table.'.manager_id', $user->id);
            }
        });
    }

    /** @return list<int> */
    public function openProjectIds(User $user): array
    {
        return $this->remember('open:'.$user->id.':'.$user->company_id, fn () => self::openTo(DB::table('cde_projects'), $user)
            ->where('company_id', $user->company_id)->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function isOpen(User $user, CdeProject $project): bool
    {
        return self::openTo(DB::table('cde_projects')->where('id', $project->id), $user)->exists();
    }

    /** A company-wide list for this person: records on projects they may open, and records without a project. */
    public function onOpenProjects(Builder $query, User $user): Builder
    {
        if ($user->canManageCompany()) {
            return $query;
        }
        $column = $query->getModel()->qualifyColumn('cde_project_id');

        return $query->where(fn ($q) => $q->whereNull($column)->orWhereIn($column, $this->openProjectIds($user)));
    }

    /**
     * Projects on which this person's role allows something, for a dropdown, plus the one the record is on now.
     *
     * @return array<int, string>
     */
    public function projectOptions(User $user, string $capability, ?int $current = null): array
    {
        return $this->openProjects(CdeProject::query(), $user)->orderBy('name')->get()
            ->filter(fn (CdeProject $project) => $project->id === $current || app(ProjectResponsibilityMatrix::class)->allows($user, $project, $capability))
            ->pluck('name', 'id')->all();
    }

    /** Projects of the company this person may open: all of them for company admins. */
    public function openProjects($projects, User $user)
    {
        $projects->where('cde_projects.company_id', $user->company_id);

        return $user->canManageCompany() ? $projects : self::openTo($projects, $user);
    }

    // ─── People ─────────────────────────────────────────────────────

    /** Who can be given work on the project: everyone who can open it. Without a project: everyone in the company. */
    public function assignable(int $companyId, ?int $projectId): Builder
    {
        $people = User::memberOf($companyId)->where('users.is_active', true);
        if (! $projectId) {
            return $people;
        }

        return $people->where(fn ($q) => $q
            ->where(fn ($admin) => $admin->hasLevelIn($companyId, ['super_admin', 'company_admin']))
            ->orWhereExists(fn ($m) => $m->from('cde_project_members as am')->whereColumn('am.user_id', 'users.id')
                ->where('am.cde_project_id', $projectId)->whereNotNull('am.project_party_id'))
            // As in openTo(): external people need an organisation, own staff do not.
            ->orWhere(fn ($staff) => $staff
                ->whereNot(fn ($w) => $w->hasLevelIn($companyId, ['external']))
                ->where(fn ($w) => $w
                    ->whereExists(fn ($m) => $m->from('cde_project_members as am')->whereColumn('am.user_id', 'users.id')
                        ->where('am.cde_project_id', $projectId)->where('am.role', '!=', self::PENDING))
                    ->orWhereExists(fn ($p) => $p->from('cde_projects as ap')->whereColumn('ap.manager_id', 'users.id')
                        ->where('ap.id', $projectId)))));
    }

    /**
     * The same people for a dropdown, plus whoever is already on the record.
     *
     * @return array<int, string>
     */
    public function assigneeOptions(int $companyId, ?int $projectId, ?int $current = null): array
    {
        $options = $this->assignable($companyId, $projectId)->orderBy('name')->pluck('name', 'id')->all();
        if ($current && ! isset($options[$current]) && $name = User::whereKey($current)->value('name')) {
            $options[$current] = $name;
        }

        return $options;
    }

    /**
     * The dropdown on a company page, where the project is chosen in the same form. Whoever is on
     * the record stays a choice, unless the record moves to another project.
     *
     * @return array<int, string>
     */
    public function peopleFor(mixed $projectId, ?Model $record, string $column): array
    {
        $projectId = (int) $projectId ?: null;
        $stays = $record && (int) $record->getAttribute('cde_project_id') === (int) $projectId;

        return $this->assigneeOptions((int) auth()->user()?->company_id, $projectId, $stays ? ((int) $record->getAttribute($column) ?: null) : null);
    }

    // ─── Records ────────────────────────────────────────────────────

    /** External people never read a record that is not on one of their projects. */
    public function limitToOwnProjects(Builder $query, User $user): void
    {
        $model = $query->getModel();
        $table = $model->getTable();
        $ids = $this->openProjectIds($user);

        if ($model instanceof CdeProject) {
            $query->whereIn($table.'.id', $ids);
        } elseif ($model->isFillable('cde_project_id')) {
            $query->whereIn($table.'.cde_project_id', $ids);
        } elseif ($model instanceof \App\Models\Client) {
            $query->whereIn($table.'.id', DB::table('cde_projects')->whereIn('id', $ids)->whereNotNull('client_id')->select('client_id'));
        } elseif ($model instanceof \App\Models\Subcontractor) {
            $query->whereIn($table.'.id', DB::table('subcontractor_packages')->whereIn('cde_project_id', $ids)->whereNotNull('subcontractor_id')->select('subcontractor_id'));
        } elseif ($model instanceof \App\Models\Asset) {
            $query->whereIn($table.'.id', DB::table('equipment_allocations')->whereIn('cde_project_id', $ids)->whereNotNull('asset_id')->select('asset_id'));
        }
    }

    /**
     * Hide the rows this person's party may not see.
     *
     * @param  \Closure(Builder, array{users: list<int>, parties: list<int>, user: User, project: CdeProject}): mixed  $own  which rows are theirs
     */
    public function limitToParty(Builder $query, User $user, string $permission, \Closure $own): void
    {
        $limited = $this->limitedProjects($user, $permission);
        if ($limited === []) {
            return;
        }

        $column = $query->getModel()->getTable().'.cde_project_id';
        $query->where(function ($q) use ($limited, $column, $own) {
            $q->whereNull($column)->orWhereNotIn($column, array_keys($limited));
            foreach ($limited as $projectId => $who) {
                $q->orWhere(fn ($mine) => $mine->where($column, $projectId)->where(fn ($w) => $own($w, $who)));
            }
        });
    }

    /** Projects this person is on without the permission: project id => who counts as "us" there. */
    private function limitedProjects(User $user, string $permission): array
    {
        if ($user->isSuperAdmin() || $user->canManageCompany()) {
            return [];
        }

        return $this->remember("limited:{$user->id}:{$user->company_id}:{$permission}", function () use ($user, $permission) {
            $matrix = app(ProjectResponsibilityMatrix::class);
            $limited = [];
            foreach ($this->memberships($user) as $projectId => $who) {
                if (! $matrix->allows($user, $who['project'], $permission)) {
                    $limited[$projectId] = $who;
                }
            }

            return $limited;
        });
    }

    /** Every project the person is a member of, with their parties there and the colleagues who share them. */
    private function memberships(User $user): array
    {
        return $this->remember('memberships:'.$user->id.':'.$user->company_id, function () use ($user) {
            $rows = DB::table('cde_project_members')->where('user_id', $user->id)->pluck('project_party_id', 'cde_project_id');
            $projects = CdeProject::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('id', $rows->keys())
                ->where('company_id', $user->company_id)->get();

            return $projects->mapWithKeys(function (CdeProject $project) use ($user, $rows) {
                $party = $rows[$project->id] ? (int) $rows[$project->id] : null;
                $users = $party ? DB::table('cde_project_members')->where('cde_project_id', $project->id)
                    ->where('project_party_id', $party)->pluck('user_id')->map(fn ($id) => (int) $id)->all() : [];

                return [$project->id => [
                    'user' => $user, 'project' => $project,
                    'parties' => $party ? [$party] : [],
                    'users' => array_values(array_unique([$user->id, ...$users])),
                ]];
            })->all();
        });
    }

    /** May this person open this record? (Rows are normally filtered by the scope; this is for direct links.) */
    public function sees(User $user, Model $record): bool
    {
        return $record->newQuery()->whereKey($record->getKey())->exists();
    }

    /**
     * May this person, who can open the project, read this record on it? For messages: unlike the
     * scope it does not depend on who is signed in or which company the person works in now.
     */
    public function mayRead(User $user, Model $record): bool
    {
        $project = $record->getAttribute('cde_project_id') ? CdeProject::withoutGlobalScopes()->find($record->getAttribute('cde_project_id')) : null;
        if (! $project || ! method_exists($record, 'visibilityPermission')
            || app(ProjectResponsibilityMatrix::class)->can($user, $project, $record::visibilityPermission())) {
            return true;
        }

        $party = (int) DB::table('cde_project_members')->where('cde_project_id', $project->id)->where('user_id', $user->id)->value('project_party_id');
        $colleagues = $party ? DB::table('cde_project_members')->where('cde_project_id', $project->id)->where('project_party_id', $party)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all() : [];
        $who = ['user' => $user, 'project' => $project, 'parties' => $party ? [$party] : [], 'users' => array_values(array_unique([$user->id, ...$colleagues]))];

        return $record->newQueryWithoutScopes()->whereKey($record->getKey())->where(fn ($q) => $record::whereTheirs($q, $who))->exists();
    }

    // ─── Memory, for one request ────────────────────────────────────

    private function remember(string $key, callable $fn): mixed
    {
        self::$memo ??= new \WeakMap;
        $request = request();
        $seen = self::$memo[$request] ?? [];
        if (! array_key_exists($key, $seen)) {
            $value = $fn();
            $seen = self::$memo[$request] ?? [];
            $seen[$key] = $value;
            self::$memo[$request] = $seen;
        }

        return $seen[$key];
    }

    public static function forget(): void
    {
        self::$memo = null;
    }
}
