<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Services\ProjectVisibility;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant scoping for models that carry a company_id.
 *
 * Applies a global company scope for every authenticated request context:
 *  - Filament panel users (web session guard)
 *  - REST API users (Sanctum Bearer tokens)                 ← was a gap
 * Super admins bypass the scope; authenticated users without a company
 * see nothing (fail-closed for orphaned accounts). Console, queue and
 * scheduler contexts resolve no user, so jobs/commands remain unscoped
 * by design (scope explicitly via `where('company_id', ...)` there).
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::creating(function ($model) {
            if (empty($model->company_id)) {
                $user = Tenancy::currentUser();

                if ($user && $user->company_id) {
                    $model->company_id = $user->company_id;
                }
            }
        });

        // Global scope: only the acting tenant's records.
        static::addGlobalScope('company', function (Builder $builder) {
            $user = Tenancy::currentUser();

            // No acting user (console / queue / guest) → no scope.
            if ($user === null) {
                return;
            }

            // Super admins see across every company (admin panel).
            if ($user->isSuperAdmin()) {
                return;
            }

            // Users WITH a company see only their company's records.
            if ($user->company_id) {
                $builder->where($builder->getModel()->getTable().'.company_id', $user->company_id);

                if ($user->isExternal()) {
                    app(ProjectVisibility::class)->limitToOwnProjects($builder, $user);
                }

                return;
            }

            // Authenticated users WITHOUT a company see NOTHING —
            // prevents orphaned accounts from reaching tenant data.
            $builder->whereRaw('1 = 0');
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
