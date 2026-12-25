<?php

namespace App\Models\Concerns;

use App\Services\ProjectVisibility;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;

/**
 * Invoices, variations and claims that have not been sent yet are only for the
 * people who prepare them: whoever manages the project's contracts, and the
 * party that wrote the draft.
 */
trait HidesDrafts
{
    /** Column with the person who wrote the record. */
    abstract public static function draftedBy(): string;

    public static function bootHidesDrafts(): void
    {
        static::addGlobalScope('drafts', function (Builder $builder) {
            if ($user = Tenancy::currentUser()) {
                app(ProjectVisibility::class)->limitToParty($builder, $user, 'manage_commercial', fn ($query, array $who) => $query
                    ->where($builder->qualifyColumn('status'), '!=', 'draft')
                    ->orWhereIn($builder->qualifyColumn(static::draftedBy()), $who['users']));
            }
        });
    }
}
