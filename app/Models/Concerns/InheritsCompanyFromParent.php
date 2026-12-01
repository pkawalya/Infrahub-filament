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
 * Other links into company data (a BOQ line's product, a transmittal item's
 * document, a task dependency's predecessor) go in:
 *
 *     protected static array $companyReferences = ['product'];
 *
 * Every parent and reference that is set must belong to the same company,
 * so a forged id can never pull another company's record into this one.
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
            $companies = $model->linkedCompanyIds();

            if ($companies === []) {
                return; // nothing linked yet; BelongsToCompany fills from the acting user
            }

            $owner = reset($companies);

            if (count(array_unique($companies)) > 1) {
                throw new AuthorizationException('This record links to data from another company.');
            }

            $user = Tenancy::currentUser();
            if ($user && ! $user->isSuperAdmin() && (int) $user->company_id !== $owner) {
                throw new AuthorizationException('This record belongs to another company.');
            }

            // Company comes from the parent; a reference alone never decides it.
            $model->company_id = $model->resolveParentCompanyId() ?? $owner;
        });
    }

    /**
     * Company of every set parent/reference, keyed by relation.
     *
     * @return array<string, int>
     */
    protected function linkedCompanyIds(): array
    {
        $companies = [];

        foreach ([...static::$companyParents, ...(static::$companyReferences ?? [])] as $relation) {
            $companyId = $this->companyOfRelation($relation);
            if ($companyId !== null) {
                $companies[$relation] = $companyId;
            }
        }

        return $companies;
    }

    protected function companyOfRelation(string $relation): ?int
    {
        /** @var BelongsTo $belongsTo */
        $belongsTo = $this->{$relation}();
        $foreignKey = $belongsTo->getForeignKeyName();

        if (empty($this->{$foreignKey})) {
            return null;
        }

        // Bypass scopes: we need the row's real owner, not "is it visible to me".
        $companyId = $belongsTo->getRelated()->newQueryWithoutScopes()
            ->where($belongsTo->getOwnerKeyName(), $this->{$foreignKey})
            ->value('company_id');

        return $companyId === null ? null : (int) $companyId;
    }

    protected function resolveParentCompanyId(): ?int
    {
        foreach (static::$companyParents as $relation) {
            $companyId = $this->companyOfRelation($relation);
            if ($companyId !== null) {
                return $companyId;
            }
        }

        return null;
    }
}
