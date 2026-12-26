<?php

namespace App\Filament\App\Support;

use Closure;

/**
 * Sorts a table by a column of a related record without joining it. A join makes
 * columns both tables have (company, project, status) ambiguous, and the list fails.
 */
class SortByRelated
{
    public static function column(string $relation, string $column): Closure
    {
        return function ($query, string $direction) use ($relation, $column) {
            $belongsTo = $query->getModel()->{$relation}();

            return $query->orderBy(
                $belongsTo->getRelated()->newQueryWithoutScopes()->select($column)
                    ->whereColumn($belongsTo->getQualifiedOwnerKeyName(), $belongsTo->getQualifiedForeignKeyName())
                    ->limit(1),
                $direction,
            );
        };
    }
}
