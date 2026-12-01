<?php

namespace App\Console\Commands;

use App\Services\CompanyBackup\PathGuard;
use App\Services\CompanyBackup\TenantDataMap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Copies legacy uploads out of folders shared by every company (drawings/,
 * site-diary-photos/ …) into companies/{id}/{folder}/ and repoints the
 * upload column, so each company's files live under its own prefix.
 *
 * Ownership is proven, not assumed: a file is relocated only when EVERY
 * reference to it — in any file-like column of any table — belongs to one
 * company. References that can't be attributed to a company count as
 * foreign. Files are COPIED, never moved, so a mistake can't take a file
 * away from anyone; originals can be cleaned up once verified.
 *
 * Safe to re-run: values already under companies/ are skipped.
 */
class RelocateSharedCompanyFiles extends Command
{
    protected $signature = 'company-files:relocate-shared {--dry-run : Report what would be copied without changing anything}';

    protected $description = 'Copy legacy shared-folder uploads under each company\'s own storage folder';

    protected const UNKNOWN = '?';

    public function __construct(protected TenantDataMap $map)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $disks = config('company_backups.file_disks', []);
        $index = $this->referenceIndex();
        $copied = 0;
        $skipped = [];
        $missing = 0;

        foreach (config('company_backups.shared_upload_columns', []) as $key => $dir) {
            [$table, $column] = explode('.', $key, 2);
            if (! Schema::hasColumn($table, $column) || ! in_array('id', $this->map->columns($table), true)) {
                continue;
            }

            $owners = $this->rowOwners($table);

            foreach (DB::table($table)->whereNotNull($column)->select(['id', $column])->cursor() as $row) {
                $companyId = array_key_first($owners[$row->id] ?? []);
                if ($companyId === null || $companyId === self::UNKNOWN || count($owners[$row->id]) !== 1) {
                    continue;
                }

                $original = $row->{$column};
                $updated = $original;

                foreach ($this->paths($original) as $path) {
                    if (! str_starts_with($path, rtrim($dir, '/').'/')) {
                        continue;
                    }

                    // Every reference anywhere must belong to this one company.
                    if (array_keys($index[$path] ?? []) !== [$companyId]) {
                        $skipped[$path] = true;

                        continue;
                    }

                    $disk = collect($disks)->first(fn ($d) => Storage::disk($d)->exists($path));
                    if (! $disk) {
                        $missing++;

                        continue;
                    }

                    $target = "companies/{$companyId}/{$path}";
                    if (! $dry && ! Storage::disk($disk)->exists($target)) {
                        Storage::disk($disk)->copy($path, $target);
                    }

                    $updated = $this->replacePath($updated, $path, $target);
                    $copied++;
                    $this->line(($dry ? '[dry] ' : '')."{$disk}:{$path} → {$target}");
                }

                if ($updated !== $original && ! $dry) {
                    DB::table($table)->where('id', $row->id)->update([$column => $updated]);
                }
            }
        }

        $this->info(($dry ? 'Would copy' : 'Copied')." {$copied} file(s). Missing on disk: {$missing}. Originals were left in place.");

        foreach (array_keys($skipped) as $path) {
            $this->warn("Not relocated (referenced outside a single company): {$path}");
        }

        return self::SUCCESS;
    }

    /**
     * path => [owner => true] for every shared-folder path referenced from
     * any file-like column of any table. Owner is a company id or "?".
     */
    protected function referenceIndex(): array
    {
        $pattern = config('company_backups.file_column_pattern');
        $sharedColumns = config('company_backups.shared_upload_columns', []);
        $index = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), false) as $table) {
            $columns = array_values(array_filter(
                $this->map->columns($table),
                fn ($c) => preg_match($pattern, $c) || isset($sharedColumns["{$table}.{$c}"])
            ));

            if ($columns === []) {
                continue;
            }

            $hasId = in_array('id', $this->map->columns($table), true);
            $owners = $hasId ? $this->rowOwners($table) : [];

            foreach (DB::table($table)->select($hasId ? ['id', ...$columns] : $columns)->cursor() as $row) {
                $rowOwners = $hasId ? ($owners[$row->id] ?? [self::UNKNOWN => true]) : [self::UNKNOWN => true];

                foreach ($columns as $column) {
                    foreach ($this->paths($row->{$column}) as $path) {
                        if (PathGuard::inSharedUploadDir($path)) {
                            $index[$path] = ($index[$path] ?? []) + $rowOwners;
                        }
                    }
                }
            }
        }

        return $index;
    }

    /** row id => [company id => true] for a table. */
    protected function rowOwners(string $table): array
    {
        $owners = [];

        if (in_array('company_id', $this->map->columns($table), true)) {
            foreach (DB::table($table)->select(['id', 'company_id'])->cursor() as $row) {
                $owners[$row->id] = [$row->company_id ?? self::UNKNOWN => true];
            }

            return $owners;
        }

        if ($this->map->owns($table)) {
            foreach (DB::table('companies')->pluck('id') as $companyId) {
                foreach ($this->map->ownedQuery($table, $companyId)->pluck("{$table}.id") as $id) {
                    $owners[$id][$companyId] = true;
                }
            }
        }

        return $owners;
    }

    /** Paths in a column value: a plain path or a JSON list of paths. */
    protected function paths(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = str_starts_with($value, '[') ? json_decode($value, true) : null;
        $candidates = is_array($decoded) ? array_filter($decoded, 'is_string') : [$value];

        return array_values(array_filter(array_map([PathGuard::class, 'normalize'], $candidates)));
    }

    protected function replacePath(string $value, string $old, string $new): string
    {
        if (str_starts_with($value, '[')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return json_encode(array_map(fn ($v) => $v === $old ? $new : $v, $decoded), JSON_UNESCAPED_SLASHES);
            }
        }

        return $value === $old ? $new : $value;
    }
}
