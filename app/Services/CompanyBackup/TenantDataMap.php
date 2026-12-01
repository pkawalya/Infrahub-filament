<?php

namespace App\Services\CompanyBackup;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Works out which rows in which tables belong to a company, from the
 * database schema itself (so new modules are covered automatically):
 *
 *  1. Tables with a `company_id` column are owned directly.
 *  2. A table without one is owned if any foreign key points at an owned
 *     table (e.g. boq_items.boq_id → boqs). Resolved to a fixpoint, so
 *     chains like boq_material_usages → boq_items → boqs work.
 *  3. A table whose ONLY parents are `users` (e.g. settings) is owned
 *     through the company's users. Tables that have some other, unowned
 *     parent (legacy `projects` tables) are NOT pulled in via users.
 *
 * Tables in config('company_backups.excluded_tables') are never owned.
 * `users` is not part of the map — it is exported/restored separately.
 */
class TenantDataMap
{
    /**
     * @var array<string, array{direct: bool, edges: list<array{column: string, parent: string, key: string}>, depth: int}>|null
     */
    protected ?array $map = null;

    /** @var array<string, list<string>> */
    protected array $columns = [];

    /**
     * Owned tables, keyed by name.
     *
     * @return array<string, array{direct: bool, edges: list<array{column: string, parent: string, key: string}>, depth: int}>
     */
    public function tables(): array
    {
        return $this->map ??= $this->build();
    }

    /** Owned tables, parents before children (safe insert order). */
    public function insertOrder(): array
    {
        $tables = $this->tables();
        uksort($tables, fn ($a, $b) => [$tables[$a]['depth'], $a] <=> [$tables[$b]['depth'], $b]);

        return array_keys($tables);
    }

    /** Owned tables, children before parents (safe delete order). */
    public function deleteOrder(): array
    {
        return array_reverse($this->insertOrder());
    }

    public function owns(string $table): bool
    {
        return isset($this->tables()[$table]);
    }

    public function columns(string $table): array
    {
        return $this->columns[$table] ??= Schema::getColumnListing($table);
    }

    /**
     * Query selecting exactly the rows of $table that belong to the company.
     * Uses the raw query builder, so soft-deleted rows are included and no
     * Eloquent global scope interferes.
     */
    public function ownedQuery(string $table, int $companyId): Builder
    {
        if ($table === 'users') {
            return $this->usersQuery($companyId);
        }

        $node = $this->tables()[$table] ?? throw new \InvalidArgumentException("Table [{$table}] is not company-owned.");

        $query = DB::table($table);

        if ($node['direct']) {
            return $query->where("{$table}.company_id", $companyId);
        }

        return $query->where(function (Builder $q) use ($node, $table, $companyId) {
            foreach ($node['edges'] as $edge) {
                $q->orWhereIn(
                    "{$table}.{$edge['column']}",
                    $this->ownedQuery($edge['parent'], $companyId)->select("{$edge['parent']}.{$edge['key']}")
                );
            }
        });
    }

    /** The company's own users (never super admins). */
    public function usersQuery(int $companyId): Builder
    {
        return DB::table('users')
            ->where('users.company_id', $companyId)
            ->where(fn (Builder $q) => $q->whereNull('users.user_type')->orWhere('users.user_type', '!=', 'super_admin'));
    }

    // ─── Graph construction ─────────────────────────────────────────

    protected function build(): array
    {
        $excluded = array_flip(config('company_backups.excluded_tables', []));
        $tables = Schema::getTableListing(Schema::getCurrentSchemaListing(), false);

        $map = [];
        $candidates = [];

        foreach ($tables as $table) {
            if (isset($excluded[$table])) {
                continue;
            }

            if (in_array('company_id', $this->columns($table), true)) {
                $map[$table] = ['direct' => true, 'edges' => [], 'depth' => 0];

                continue;
            }

            // Single-column FKs only; self references never define ownership.
            $fks = [];
            foreach (Schema::getForeignKeys($table) as $fk) {
                if (count($fk['columns']) === 1 && $fk['foreign_table'] !== $table) {
                    $fks[] = [
                        'column' => $fk['columns'][0],
                        'parent' => $fk['foreign_table'],
                        'key' => $fk['foreign_columns'][0],
                    ];
                }
            }

            if ($fks !== []) {
                $candidates[$table] = $fks;
            }
        }

        // Pass 1: ownership through non-user parents, to a fixpoint.
        do {
            $changed = false;

            foreach ($candidates as $table => $fks) {
                if (isset($map[$table])) {
                    continue;
                }

                foreach ($fks as $fk) {
                    if ($fk['parent'] !== 'users' && isset($map[$fk['parent']])) {
                        $map[$table] = ['direct' => false, 'edges' => [], 'depth' => 0];
                        $changed = true;

                        break;
                    }
                }
            }
        } while ($changed);

        // Edges = every FK to an owned (non-user) parent; a row is owned
        // if ANY of them matches (nullable FKs don't hide rows).
        foreach ($candidates as $table => $fks) {
            if (! isset($map[$table])) {
                continue;
            }

            $map[$table]['edges'] = array_values(array_filter(
                $fks,
                fn ($fk) => $fk['parent'] !== 'users' && isset($map[$fk['parent']])
            ));
        }

        // Pass 2: tables whose only parents are users.
        foreach ($candidates as $table => $fks) {
            if (isset($map[$table])) {
                continue;
            }

            $userFks = array_values(array_filter($fks, fn ($fk) => $fk['parent'] === 'users'));

            if ($userFks !== [] && count($userFks) === count($fks)) {
                $map[$table] = ['direct' => false, 'edges' => $userFks, 'depth' => 1];
            }
        }

        foreach (array_keys($map) as $table) {
            $map[$table]['depth'] = $this->depth($map, $table, []);
        }

        return $map;
    }

    protected function depth(array $map, string $table, array $visiting): int
    {
        if ($map[$table]['direct'] || isset($visiting[$table])) {
            return 0;
        }

        $visiting[$table] = true;
        $max = 0;

        foreach ($map[$table]['edges'] as $edge) {
            $parentDepth = $edge['parent'] === 'users' ? 0 : $this->depth($map, $edge['parent'], $visiting);
            $max = max($max, $parentDepth + 1);
        }

        return $max;
    }
}
