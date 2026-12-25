<?php

namespace App\Services;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * One person, one account, many companies.
 *
 * company_user is the source of truth: per company it holds the person's
 * access level (user_type), the roles they hold THERE (role_ids) and
 * whether the membership is active. users.company_id / users.user_type /
 * the user's Spatie roles describe the company they are working in right
 * now (the "active" company) — every tenancy scope, policy and permission
 * check reads those, so switching company re-materialises them from that
 * company's membership. A manager in company A is therefore never a
 * manager in company B unless B made them one.
 */
class CompanyMembership
{
    /** Access levels a company can give, with plain-language descriptions. */
    public const LEVELS = [
        'company_admin' => ['Company admin', 'Everything: all projects, people, settings and billing.'],
        'manager' => ['Manager', 'Runs projects: creates and approves work, manages project teams.'],
        'technician' => ['Field / technician', 'Site work on their projects: tasks, diaries, attendance, safety.'],
        'member' => ['Member', 'Works on the projects they are added to.'],
        'external' => ['External', 'Clients, consultants, subcontractors and authorities: only the projects you invite them to, nothing about the company.'],
    ];

    /** Roles that are never stored per company. */
    protected const PLATFORM_ROLES = ['super_admin', 'panel_user'];

    // ─── Queries ────────────────────────────────────────────────────

    public function membership(User $user, int $companyId): ?object
    {
        return DB::table('company_user')->where('user_id', $user->id)->where('company_id', $companyId)->first();
    }

    /** Companies this person can work in (active membership, active company). */
    public function companiesFor(User $user): Collection
    {
        return Company::query()
            ->join('company_user', 'company_user.company_id', '=', 'companies.id')
            ->where('company_user.user_id', $user->id)
            ->where('company_user.is_active', true)
            ->where('companies.is_active', true)
            ->orderBy('companies.name')
            ->get(['companies.*', 'company_user.user_type as membership_level']);
    }

    /** True when the account is used by more than one company. */
    public function isShared(User $user): bool
    {
        return DB::table('company_user')->where('user_id', $user->id)->where('is_active', true)->count() > 1;
    }

    // ─── Changes ────────────────────────────────────────────────────

    /**
     * Add the person to a company, or update their membership there.
     * A null level / roles keeps what they already have (new: "member").
     */
    public function grant(User $user, Company|int $company, ?string $level = null, ?array $roleIds = null, array $attributes = []): void
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        // Roles may have been changed directly on the user (seeders, older
        // screens): capture the live state of the active company first.
        if ((int) $user->company_id === (int) $companyId && $this->membership($user, $companyId)) {
            $this->snapshot($user);
        }

        $existing = $this->membership($user, $companyId);

        $level ??= $existing->user_type ?? 'member';
        if ($roleIds === null) {
            // Only an ACTIVE membership's roles carry over: re-joining after a
            // removal never restores roles held before.
            $kept = ($existing && $existing->is_active) ? json_decode($existing->role_ids ?? '[]', true) : [];
            $roleIds = $kept && $existing->user_type === $level
                ? $kept
                : $this->rolesForLevel($level, $companyId, $existing ? json_decode($existing->role_ids ?? '[]', true) : []);
        }

        DB::table('company_user')->updateOrInsert(
            ['company_id' => $companyId, 'user_id' => $user->id],
            array_merge([
                'user_type' => $level,
                'role_ids' => json_encode(array_values(array_map('intval', $this->allowedRoleIds($roleIds, $companyId)))),
                'is_active' => true,
                'updated_at' => now(),
            ], $existing ? [] : ['created_at' => now()], $attributes)
        );

        if (! $user->company_id) {
            $user->forceFill(['company_id' => $companyId])->saveQuietly();
        }

        if ((int) $user->company_id === (int) $companyId) {
            $this->materialize($user);
        }

        Company::find($companyId)?->bustLimitCaches();
    }

    /**
     * Remove the person from a company (and its projects). Their account and
     * other companies are untouched.
     */
    public function revoke(User $user, Company|int $company): void
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        DB::table('company_user')->where('company_id', $companyId)->where('user_id', $user->id)
            ->update(['is_active' => false, 'role_ids' => json_encode([]), 'updated_at' => now()]);

        // Withdraw pending invitations to this company, so an old link can't
        // bring the person (or their previous level) back.
        DB::table('company_invitations')->where('company_id', $companyId)->where('user_id', $user->id)
            ->where('status', 'pending')->update(['status' => 'revoked', 'updated_at' => now()]);
        DB::table('project_invitations')->where('company_id', $companyId)->where('email', $user->email)
            ->where('status', 'pending')->update(['status' => 'revoked', 'updated_at' => now()]);

        $projectIds = CdeProject::withoutGlobalScopes()->where('company_id', $companyId)->pluck('id')->all();
        DB::table('cde_project_members')->where('user_id', $user->id)->whereIn('cde_project_id', $projectIds)->delete();
        \App\Models\ProjectGroup::forgetUser($user->id, $projectIds);

        if ((int) $user->company_id === (int) $companyId) {
            $next = $this->companiesFor($user)->first();
            if ($next) {
                $this->switchTo($user, $next->id, snapshot: false);
            } else {
                // No company left: fail closed (no tenant data, no panel access).
                $user->forceFill(['company_id' => null])->saveQuietly();
                $user->syncRoles([]);
                $this->flush($user);
            }
        }

        Company::find($companyId)?->bustLimitCaches();
    }

    /** Make another of the person's companies the active one. */
    public function switchTo(User $user, int $companyId, bool $snapshot = true): bool
    {
        $membership = $this->membership($user, $companyId);
        $company = Company::find($companyId);

        if (! $membership || ! $membership->is_active || ! $company?->is_active) {
            return false;
        }

        if ($snapshot) {
            $this->snapshot($user);
        }

        $user->forceFill(['company_id' => $companyId])->saveQuietly();
        $this->materialize($user);

        return true;
    }

    /**
     * After login (and on each request): the active company must still be
     * one the person belongs to; otherwise move them to one that is.
     */
    public function ensureActiveCompany(User $user): void
    {
        if ($user->isSuperAdmin() || $user->user_type === 'client') {
            return;
        }

        $membership = $user->company_id ? $this->membership($user, $user->company_id) : null;
        if ($membership && $membership->is_active && $user->company?->is_active) {
            return;
        }

        $next = $this->companiesFor($user)->first();
        if ($next) {
            $this->switchTo($user, $next->id, snapshot: false);
        }
    }

    // ─── Internals ──────────────────────────────────────────────────

    /** Copy the active company's level + roles from the membership onto the user. */
    public function materialize(User $user): void
    {
        if ($user->isSuperAdmin() || ! $user->company_id) {
            return;
        }

        $membership = $this->membership($user, $user->company_id);
        if (! $membership) {
            return;
        }

        $roleIds = $this->allowedRoleIds(json_decode($membership->role_ids ?? 'null', true)
            ?? $this->rolesForLevel($membership->user_type ?? 'member', $user->company_id, []), $user->company_id);

        // The shared panel role can view company-wide lists: never for outside people.
        if ($membership->user_type !== 'external' && $panelUser = Role::where('name', 'panel_user')->whereNull('company_id')->value('id')) {
            $roleIds[] = $panelUser;
        }

        $user->forceFill(['user_type' => $membership->user_type ?? 'member'])->saveQuietly();
        $user->syncRoles(Role::whereIn('id', array_unique($roleIds))->get());
        $this->flush($user);
    }

    /** Save the active company's current level + roles back to its membership. */
    protected function snapshot(User $user): void
    {
        if (! $user->company_id || $user->isSuperAdmin()) {
            return;
        }

        $roleIds = $user->roles()->pluck('roles.id')->all();

        DB::table('company_user')->where('company_id', $user->company_id)->where('user_id', $user->id)->update([
            'user_type' => $user->user_type,
            'role_ids' => json_encode(array_values(array_map('intval', $this->allowedRoleIds($roleIds, $user->company_id)))),
            'updated_at' => now(),
        ]);
    }

    /** The role matching an access level, plus any company-specific roles to keep. */
    public function rolesForLevel(string $level, int $companyId, array $keep): array
    {
        $levelRole = Role::whereNull('company_id')->where('name', $level)->value('id');
        $custom = Role::whereIn('id', $keep)->where('company_id', $companyId)->pluck('id')->all();

        return array_values(array_filter(array_unique([$levelRole, ...$custom])));
    }

    /** Only shared role templates and this company's own roles; never platform roles. */
    public function allowedRoleIds(array $roleIds, int $companyId): array
    {
        if ($roleIds === []) {
            return [];
        }

        return Role::whereIn('id', $roleIds)
            ->whereNotIn('name', self::PLATFORM_ROLES)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function flush(User $user): void
    {
        $user->unsetRelation('roles')->unsetRelation('permissions')->unsetRelation('company');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        ProjectResponsibilityMatrix::forget();
        \Illuminate\Support\Once::flush();
    }
}
