<?php

namespace App\Models;

use App\Models\Concerns\HasHashedRouteKey;
use App\Models\Concerns\HasPasswordHistory;
use App\Observers\UserObserver;
use BezhanSalleh\FilamentShield\Traits\HasPanelShield;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[ObservedBy(UserObserver::class)]
class User extends Authenticatable implements FilamentUser, HasEmailAuthentication
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasHashedRouteKey, HasPanelShield, HasPasswordHistory, HasRoles, Notifiable, SoftDeletes;

    /**
     * Temporarily holds the plain-text password so the Observer
     * can include it in the welcome email. Never persisted.
     */
    public ?string $plainPassword = null;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'must_change_password',
        'google_id',
        'company_id',
        'user_type',
        'job_title',
        'department',
        'phone',
        'avatar',
        'timezone',
        'is_active',
        'has_email_authentication',
        'bypass_2fa',
        'last_login_at',
        'password_changed_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'has_email_authentication' => 'boolean',
            'bypass_2fa' => 'boolean',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    // ─── Relationships ───────────────────────────────────────
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * All companies this user belongs to via pivot table.
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_user')
            ->withPivot(['user_type', 'job_title', 'department', 'phone', 'is_active'])
            ->withTimestamps();
    }

    public function belongsToCompany(int|Company $company): bool
    {
        $companyId = $company instanceof Company ? $company->id : $company;
        if ($this->company_id === $companyId) {
            return true;
        }

        return $this->companies()->where('companies.id', $companyId)->exists();
    }

    public function attachToCompany(int|Company $company, array $attributes = []): void
    {
        // Membership (access level + roles per company) is owned by CompanyMembership.
        $level = $attributes['user_type'] ?? $this->user_type ?? 'member';
        unset($attributes['user_type']);

        app(\App\Services\CompanyMembership::class)->grant($this, $company, $level, null, array_filter([
            'job_title' => $attributes['job_title'] ?? $this->job_title,
            'department' => $attributes['department'] ?? $this->department,
            'phone' => $attributes['phone'] ?? $this->phone,
        ], fn ($v) => $v !== null));
    }

    /**
     * All CDE projects this user is a member of (across any company).
     * Enables: $user->cdeProjects, eager-loading, and cross-company project queries.
     */
    public function cdeProjects(): BelongsToMany
    {
        return $this->belongsToMany(CdeProject::class, 'cde_project_members')
            ->withPivot('role', 'invited_by')
            ->withTimestamps();
    }

    // ─── User Type Checks ────────────────────────────────────
    public function isSuperAdmin(): bool
    {
        return $this->user_type === 'super_admin';
    }

    public function isCompanyAdmin(): bool
    {
        return $this->user_type === 'company_admin';
    }

    /** Client, consultant, subcontractor…: sees only the projects they are invited to. */
    public function isExternal(): bool
    {
        return $this->user_type === 'external';
    }

    public function canManageCompany(): bool
    {
        return in_array($this->user_type, ['super_admin', 'company_admin']);
    }

    public function hasModuleAccess(string $code): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if (! $this->company_id || ! $this->company) {
            return false;
        }

        return $this->company->hasModule($code);
    }

    /**
     * Check if user has a specific module permission.
     * Combines company-level module access with user-level granular permission.
     * Super admins and company admins bypass permission checks.
     *
     * @param  string  $permission  e.g. 'projects.view', 'financials.approve'
     */
    public function hasModulePermission(string $permission): bool
    {
        if ($this->isSuperAdmin() || $this->isCompanyAdmin()) {
            return true;
        }

        // False, not an error, for a permission that was never set up.
        return $this->checkPermissionTo($permission);
    }

    /**
     * Check if user can perform an action on a module.
     * Syntactic sugar: canModule('projects', 'view') === hasModulePermission('projects.view')
     */
    public function canModule(string $module, string $action = 'view'): bool
    {
        return $this->hasModulePermission("{$module}.{$action}");
    }

    // ─── Panel Access ────────────────────────────────────────
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'admin') {
            return $this->is_active && $this->isSuperAdmin();
        }

        if ($panel->getId() === 'client') {
            return $this->is_active && $this->user_type === 'client';
        }

        // App panel: require active user + active company
        return $this->is_active
            && $this->company_id
            && $this->company?->is_active;
    }

    // ─── Scopes ──────────────────────────────────────────────
    public function scopeInCompany($query, $companyId = null)
    {
        return $query->where('company_id', $companyId ?? auth()->user()?->company_id);
    }

    /**
     * People who belong to a company (active membership), whichever company
     * they are working in right now. Use this — not where('company_id') —
     * to list a company's people (assignee pickers, notification recipients).
     */
    public function scopeMemberOf($query, ?int $companyId)
    {
        // External people pick from the people on their projects, not the company's staff list.
        $viewer = \App\Support\Tenancy::currentUser();
        if ($viewer?->isExternal()) {
            $query->whereIn('users.id', \Illuminate\Support\Facades\DB::table('cde_project_members')
                ->whereIn('cde_project_id', app(\App\Services\ProjectVisibility::class)->openProjectIds($viewer))->select('user_id'));
        }

        return $query->whereExists(fn ($q) => $q->from('company_user')
            ->whereColumn('company_user.user_id', 'users.id')
            ->where('company_user.company_id', $companyId)
            ->where('company_user.is_active', true));
    }

    /**
     * Access level IN a given company (from the membership), not the level
     * of whichever company the person is working in right now.
     */
    /** Has this person been in: signed in, or chosen a password (older sign-ins were not recorded)? */
    public function hasJoined(): bool
    {
        return $this->last_login_at !== null || $this->password_changed_at !== null;
    }

    public function scopeJoined($query, bool $joined = true)
    {
        return $joined
            ? $query->where(fn ($q) => $q->whereNotNull('users.last_login_at')->orWhereNotNull('users.password_changed_at'))
            : $query->whereNull('users.last_login_at')->whereNull('users.password_changed_at');
    }

    public function scopeHasLevelIn($query, ?int $companyId, array $levels)
    {
        return $query->whereExists(fn ($q) => $q->from('company_user')
            ->whereColumn('company_user.user_id', 'users.id')
            ->where('company_user.company_id', $companyId)
            ->where('company_user.is_active', true)
            ->whereIn('company_user.user_type', $levels));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // ─── Email 2FA (Filament Native) — MANDATORY ─────────────
    public function hasEmailAuthentication(): bool
    {
        // Check global setting first
        $configEnabled = config('security.login.enforce_2fa', true);
        $isEnforcedGlobally = filter_var(\App\Models\Setting::getValue('enforce_2fa', $configEnabled), FILTER_VALIDATE_BOOLEAN);

        if ($this->bypass_2fa) {
            return false;
        }

        return $isEnforcedGlobally || $this->has_email_authentication;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->update(['has_email_authentication' => $condition]);
    }

    public static array $userTypes = [
        'super_admin' => 'Super Admin',
        'company_admin' => 'Company Admin',
        'manager' => 'Manager',
        'member' => 'Team Member',
        'technician' => 'Technician',
        'external' => 'External',
        'client' => 'Client',
    ];

    // ─── Password Reset ─────────────────────────────────────
    /**
     * Send a branded password reset notification using the
     * EmailTemplate system instead of Laravel's default.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }
}
