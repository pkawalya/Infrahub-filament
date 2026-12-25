<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Defaults for EVERY Filament table (all panels, resources, relation
 * managers and module pages). Registered once in AppServiceProvider.
 *
 * These run when a table/column is created, BEFORE its own definition, so
 * anything a table sets explicitly (e.g. ->paginated(false), or a column's
 * own ->toggleable(isToggledHiddenByDefault: true)) still wins.
 */
class TableStandards
{
    /** Rarely needed in day-to-day work: available via the column picker, hidden until chosen. */
    public const HIDDEN_BY_DEFAULT = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /** Secondary text that crowds narrow screens: shown from 1024px (lg) up. */
    public const LARGE_SCREENS_ONLY = ['notes', 'remarks', 'comments', 'email', 'phone', 'address'];

    public static function register(): void
    {
        Table::configureUsing(fn (Table $table) => $table
            // Alternating rows: easier to follow a row across a full-width table.
            ->striped()
            // Coming back to a list keeps the user's filters, search and sort.
            ->persistFiltersInSession()
            ->persistSearchInSession()
            ->persistSortInSession()
            // Full-width screens show more rows; 10 left most of the screen empty.
            // No "0" bubble on the filter button when nothing is filtered.
            ->filtersTriggerAction(fn (Action $action) => $action->extraAttributes(
                fn () => $table->getActiveFiltersCount() ? [] : ['class' => 'ih-no-filters']
            ))
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25));

        // Stored codes read as words: under_review -> Under review. A column's own format still wins.
        TextColumn::configureUsing(fn (TextColumn $column) => $column->formatStateUsing(
            static fn (TextColumn $column, $state) => $column->isBadge() && is_string($state) && preg_match('/^[a-z]+(_[a-z0-9]+)*$/', $state)
                ? Str::ucfirst(str_replace('_', ' ', $state))
                : $state
        ));

        Column::configureUsing(function (Column $column): void {
            // Relation columns ("creator.email") are judged by their last segment.
            $name = Str::afterLast($column->getName(), '.');

            // Every column can be shown/hidden from the column picker.
            $column->toggleable(isToggledHiddenByDefault: in_array($name, self::HIDDEN_BY_DEFAULT, true));

            if (in_array($name, self::LARGE_SCREENS_ONLY, true)) {
                $column->visibleFrom('lg');
            }
        });
    }
}
