<?php

namespace App\Models\Concerns;

use App\Support\Tenancy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For child records (BOQ items, invoice lines, document versions …): the
 * company always comes from the PARENT record, never from whoever is
 * logged in, and must match the acting user's company.
 *
 * Use together with BelongsToCompany, and declare the parent relation(s):
 *
 *     protected static array $companyParents = ['boq'];
 *
 * The first parent that is set wins (e.g. a comment on a document OR a folder).
 *
 * Why: before this, a child row carried no company_id at all, so any query
 * that loaded children directly (API, exports, widgets) could return rows of
 * another company. And without the match check, a forged parent id would
 * let one company write rows into another company's records.
 */
trait InheritsCompanyFromParent
{
    public static function bootInheritsCompanyFromParent(): void
    {
        static::saving(function ($model) {
            $parentCompanyId = $model->resolveParentCompanyId();

            if ($parentCompanyId === null) {
                return; // parent not set; BelongsToCompany fills from the acting user
            }

            $user = Tenancy::currentUser();
            if ($user && ! $user->isSuperAdmin() && (int) $user->company_id !== (int) $parentCompanyId) {
                throw new AuthorizationException('This record belongs to another company.');
            }

            $model->company_id = $parentCompanyId;
        });
    }

    protected function resolveParentCompanyId(): ?int
    {
        foreach (static::$companyParents as $relation) {
            /** @var BelongsTo $belongsTo */
            $belongsTo = $this->{$relation}();
            $foreignKey = $belongsTo->getForeignKeyName();

            if (empty($this->{$foreignKey})) {
                continue;
            }

            // Bypass scopes: we need the parent's real owner, not "is it visible to me".
            $companyId = $belongsTo->getRelated()->newQueryWithoutScopes()
                ->where($belongsTo->getOwnerKeyName(), $this->{$foreignKey})
                ->value('company_id');

            if ($companyId !== null) {
                return (int) $companyId;
            }
        }

        return null;
    }
}
