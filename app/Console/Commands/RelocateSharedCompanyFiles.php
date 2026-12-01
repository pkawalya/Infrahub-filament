<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyBackup\PathGuard;
use App\Services\CompanyBackup\TenantDataMap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Moves legacy uploads out of folders shared by every company (drawings/,
 * site-diary-photos/ …) into companies/{id}/{folder}/, and rewrites the
 * referencing column. Afterwards each company's files live under its own
 * prefix, so backups and access checks no longer need ownership guesswork.
 *
 * Safe to re-run: rows already pointing under companies/ are skipped.
 * A file referenced by more than one company is left in place and reported.
 */
class RelocateSharedCompanyFiles extends Command
{
    protected $signature = 'company-files:relocate-shared {--dry-run : Report what would move without changing anything}';

    protected $description = 'Move legacy shared-folder uploads under each company\'s own storage folder';

    public function handle(TenantDataMap $map): int
    {
        $dry = (bool) $this->option('dry-run');
        $disks = config('company_backups.file_disks', []);
        $moved = 0;
        $conflicts = [];
        $missing = 0;

        // path => company id that references it (detect shared references first).
        $owners = [];
        foreach (Company::pluck('id') as $companyId) {
            foreach (config('company_backups.shared_upload_columns', []) as $key => $dir) {
                [$table, $column] = explode('.', $key, 2);
                if (! Schema::hasColumn($table, $column) || ! $map->owns($table)) {
                    continue;
                }
                foreach ($map->ownedQuery($table, $companyId)->whereNotNull("{$table}.{$column}")->pluck("{$table}.{$column}") as $value) {
                    foreach ($this->paths($value) as $path) {
                        if (str_starts_with($path, rtrim($dir, '/').'/')) {
                            $owners[$path][$companyId] = true;
                        }
                    }
                }
            }
        }

        foreach ($owners as $path => $companies) {
            if (count($companies) > 1) {
                $conflicts[] = $path;
            }
        }

        foreach (config('company_backups.shared_upload_columns', []) as $key => $dir) {
            [$table, $column] = explode('.', $key, 2);
            if (! Schema::hasColumn($table, $column) || ! $map->owns($table)) {
                continue;
            }

            foreach (Company::pluck('id') as $companyId) {
                $rows = $map->ownedQuery($table, $companyId)
                    ->whereNotNull("{$table}.{$column}")
                    ->get(["{$table}.id", "{$table}.{$column}"]);

                foreach ($rows as $row) {
                    $original = $row->{$column};
                    $updated = $original;

                    foreach ($this->paths($original) as $path) {
                        if (! str_starts_with($path, rtrim($dir, '/').'/') || in_array($path, $conflicts, true)) {
                            continue;
                        }

                        $target = "companies/{$companyId}/{$path}";
                        $disk = collect($disks)->first(fn ($d) => Storage::disk($d)->exists($path));

                        if (! $disk) {
                            $missing++;

                            continue;
                        }

                        if (! $dry) {
                            Storage::disk($disk)->move($path, $target);
                        }

                        $updated = $this->replacePath($updated, $path, $target);
                        $moved++;
                        $this->line(($dry ? '[dry] ' : '')."{$disk}:{$path} → {$target}");
                    }

                    if ($updated !== $original && ! $dry) {
                        DB::table($table)->where('id', $row->id)->update([$column => $updated]);
                    }
                }
            }
        }

        $this->info(($dry ? 'Would move' : 'Moved')." {$moved} file(s). Missing on disk: {$missing}.");

        foreach ($conflicts as $path) {
            $this->warn("Left in place (referenced by more than one company): {$path}");
        }

        return self::SUCCESS;
    }

    /** Paths in a column value: a plain path or a JSON list of paths. */
    protected function paths(?string $value): array
    {
        if ($value === null || $value === '') {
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
