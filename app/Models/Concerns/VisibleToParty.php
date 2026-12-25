<?php

namespace App\Models\Concerns;

use App\Services\ProjectVisibility;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;

/**
 * Project records that not every party may see (see ProjectVisibility).
 *
 * The model names the permission that shows all of them, and, optionally, which
 * rows belong to a party that does not have it.
 */
trait VisibleToParty
{
    /** Permission from ProjectResponsibilityMatrix::SEES that shows every row. */
    abstract public static function visibilityPermission(): string;

    /**
     * Rows a party sees without that permission; none unless the model says so.
     *
     * @param  array{users: list<int>, parties: list<int>, user: \App\Models\User, project: \App\Models\CdeProject}  $who
     */
    public static function whereTheirs($query, array $who): void
    {
        $query->whereRaw('1 = 0');
    }

    public static function bootVisibleToParty(): void
    {
        static::addGlobalScope('visibility', function (Builder $builder) {
            $user = Tenancy::currentUser();
            if ($user) {
                app(ProjectVisibility::class)->limitToParty($builder, $user, static::visibilityPermission(),
                    fn ($query, array $who) => static::whereTheirs($query, $who));
            }
        });
    }
}
