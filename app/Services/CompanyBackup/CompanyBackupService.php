<?php

namespace App\Services\CompanyBackup;

use App\Models\Company;
use App\Models\CompanyBackup;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Builds a self-contained, signed archive of one company's data + files.
 *
 * Archive layout:
 *   manifest.json            — format, company, schema version, checksums, HMAC signature
 *   data/{table}.jsonl       — one JSON row per line (users without secrets)
 *   files/{disk}/{path}      — every file the company owns
 *
 * Files collected:
 *   - everything under companies/{id}/ on each configured disk, plus
 *   - any path referenced from a file-like column of an exported row
 *     (covers uploads in shared folders such as drawings/, site-diary-photos/).
 */
class CompanyBackupService
{
    public const FORMAT = 'infrahub-company-backup';

    public const FORMAT_VERSION = 1;

    public function __construct(protected TenantDataMap $map) {}

    /**
     * Create a backup synchronously and return its record.
     * Callers that must not block (UI) dispatch CreateCompanyBackupJob instead.
     */
    public function create(Company $company, string $type = CompanyBackup::TYPE_MANUAL, ?int $userId = null, ?CompanyBackup $record = null): CompanyBackup
    {
        $record ??= CompanyBackup::create([
            'company_id' => $company->id,
            'type' => $type,
            'status' => CompanyBackup::STATUS_PENDING,
            'created_by' => $userId,
        ]);

        $record->update(['status' => CompanyBackup::STATUS_RUNNING, 'error' => null]);

        $workDir = storage_path('app/tmp/company-backup-'.Str::uuid());
        File::ensureDirectoryExists($workDir.'/data');

        try {
            $manifest = $this->writeArchive($company, $workDir);

            $disk = config('company_backups.disk');
            $path = config('company_backups.root')."/{$company->id}/".now()->format('Ymd-His')."-{$type}-{$record->id}.zip";

            $stream = fopen($workDir.'/archive.zip', 'rb');
            Storage::disk($disk)->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $record->update([
                'status' => CompanyBackup::STATUS_COMPLETED,
                'disk' => $disk,
                'path' => $path,
                'size_bytes' => Storage::disk($disk)->size($path),
                'tables_count' => count($manifest['tables']),
                'rows_count' => array_sum(array_column($manifest['tables'], 'rows')),
                'files_count' => count($manifest['files']),
                'summary' => [
                    'tables' => array_map(fn ($t) => $t['rows'], $manifest['tables']),
                    'missing_files' => $manifest['missing_files'],
                ],
                'completed_at' => now(),
            ]);

            $this->prune($company, $type);
        } catch (\Throwable $e) {
            $record->update(['status' => CompanyBackup::STATUS_FAILED, 'error' => Str::limit($e->getMessage(), 2000)]);

            throw $e;
        } finally {
            File::deleteDirectory($workDir);
        }

        return $record->fresh();
    }

    /** Delete archives beyond the per-type retention count. */
    public function prune(Company $company, string $type): void
    {
        $keep = (int) config("company_backups.retention.{$type}", 10);

        CompanyBackup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('type', $type)
            ->whereIn('status', [CompanyBackup::STATUS_COMPLETED, CompanyBackup::STATUS_FAILED])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->slice($keep)
            ->each(function (CompanyBackup $old) {
                $old->deleteArchive();
                $old->delete();
            });
    }

    // ─── Archive writing ────────────────────────────────────────────

    protected function writeArchive(Company $company, string $workDir): array
    {
        $tables = [];
        $referencedPaths = [];

        // Users first (sanitised), then every owned table.
        $tables['users'] = $this->dumpTable(
            $this->map->usersQuery($company->id),
            'users',
            $workDir,
            $referencedPaths,
            config('company_backups.user_secret_columns', [])
        );

        foreach ($this->map->insertOrder() as $table) {
            $tables[$table] = $this->dumpTable($this->map->ownedQuery($table, $company->id), $table, $workDir, $referencedPaths);
        }

        [$files, $missing] = $this->collectFiles($company, $referencedPaths, $workDir);

        $manifest = [
            'format' => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            'app_version' => config('app.version', 'unknown'),
            'company_id' => $company->id,
            'company_name' => $company->name,
            'created_at' => now()->toIso8601String(),
            'schema_migration' => DB::table('migrations')->orderByDesc('id')->value('migration'),
            'tables' => $tables,
            // `local` is only needed while zipping; keep it out of the manifest.
            'files' => array_map(fn ($f) => array_diff_key($f, ['local' => true]), $files),
            'missing_files' => $missing,
        ];
        $manifest['signature'] = ArchiveSignature::sign($manifest);

        $zip = new ZipArchive;
        if ($zip->open($workDir.'/archive.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create backup archive.');
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        foreach (array_keys($tables) as $table) {
            $zip->addFile("{$workDir}/data/{$table}.jsonl", "data/{$table}.jsonl");
        }

        foreach ($files as $file) {
            $zip->addFile($file['local'], "files/{$file['disk']}/{$file['path']}");
        }

        if (! $zip->close()) {
            throw new \RuntimeException('Could not finalise backup archive.');
        }

        return $manifest;
    }

    /**
     * Stream rows into data/{table}.jsonl. Returns row count + checksum.
     */
    protected function dumpTable($query, string $table, string $workDir, array &$referencedPaths, array $dropColumns = []): array
    {
        $file = "{$workDir}/data/{$table}.jsonl";
        $handle = fopen($file, 'wb');
        $rows = 0;
        $pattern = config('company_backups.file_column_pattern');
        $fileColumns = array_values(array_filter($this->map->columns($table), fn ($c) => preg_match($pattern, $c)));

        $iterator = in_array('id', $this->map->columns($table), true)
            ? $query->lazyById(1000, "{$table}.id", 'id')
            : $query->cursor();

        foreach ($iterator as $row) {
            $row = (array) $row;

            foreach ($dropColumns as $column) {
                unset($row[$column]);
            }

            foreach ($fileColumns as $column) {
                foreach ($this->pathsIn($row[$column] ?? null) as $path) {
                    $referencedPaths[$path]["{$table}.{$column}"] = [$table, $column];
                }
            }

            fwrite($handle, json_encode(RowCodec::encode($row), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            $rows++;
        }

        fclose($handle);

        return ['rows' => $rows, 'sha256' => hash_file('sha256', $file)];
    }

    /**
     * @return array{0: list<array{disk: string, path: string, size: int, sha256: string, local: string}>, 1: list<string>}
     */
    protected function collectFiles(Company $company, array $referencedPaths, string $workDir): array
    {
        $prefix = "companies/{$company->id}";
        $found = [];   // "disk:path" => [disk, path]

        foreach (config('company_backups.file_disks', []) as $disk) {
            foreach (Storage::disk($disk)->allFiles($prefix) as $path) {
                $found["{$disk}:{$path}"] = [$disk, $path];
            }
        }

        $missing = [];

        // Referenced paths are user-influenced (any text column could hold
        // one), so a reference alone never proves ownership:
        //  - companies/{this}/…   already collected above by prefix;
        //  - companies/{other}/…  never;
        //  - shared legacy dirs   only via their own upload column, and only
        //                         if no other company references the file;
        //  - anything else        never.
        foreach ($referencedPaths as $path => $sources) {
            if (str_starts_with($path, 'companies/')) {
                $ownMissing = str_starts_with($path, $prefix.'/')
                    && ! collect(config('company_backups.file_disks', []))->contains(fn ($d) => isset($found["{$d}:{$path}"]));
                if ($ownMissing) {
                    $missing[] = $path;
                }

                continue;
            }

            if (! $this->isOwnedSharedFile($company, $path, $sources)) {
                continue;
            }

            $located = false;
            foreach (config('company_backups.file_disks', []) as $disk) {
                if (Storage::disk($disk)->exists($path)) {
                    $found["{$disk}:{$path}"] = [$disk, $path];
                    $located = true;

                    break;
                }
            }

            if (! $located) {
                $missing[] = $path;
            }
        }

        $files = [];
        foreach ($found as [$disk, $path]) {
            $local = $this->localCopy($disk, $path, $workDir);
            $files[] = [
                'disk' => $disk,
                'path' => $path,
                'size' => filesize($local),
                'sha256' => hash_file('sha256', $local),
                'local' => $local,
            ];
        }

        return [$files, $missing];
    }

    /** Local filesystem path for a stored file (downloads cloud files to the work dir). */
    protected function localCopy(string $disk, string $path, string $workDir): string
    {
        $storage = Storage::disk($disk);

        if ($storage instanceof FilesystemAdapter && config("filesystems.disks.{$disk}.driver") === 'local') {
            return $storage->path($path);
        }

        $target = "{$workDir}/files/{$disk}/".md5($path);
        File::ensureDirectoryExists(dirname($target));
        $in = $storage->readStream($path);
        $out = fopen($target, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $target;
    }

    /**
     * Is a file in a legacy shared folder provably this company's?
     *
     *  (a) It is referenced from the exact upload column that writes to its
     *      folder (config company_backups.shared_upload_columns) — a path
     *      typed into any other field never counts; and
     *  (b) no row outside this company references it in ANY of those upload
     *      columns. Fails closed when ownership cannot be checked.
     *
     * @param  array<string, array{0: string, 1: string}>  $sources  keyed "table.column"
     */
    protected function isOwnedSharedFile(Company $company, string $path, array $sources): bool
    {
        $uploadColumns = config('company_backups.shared_upload_columns', []);

        $viaUploadColumn = collect(array_keys($sources))->contains(
            fn (string $key) => isset($uploadColumns[$key]) && str_starts_with($path, rtrim($uploadColumns[$key], '/').'/')
        );

        if (! $viaUploadColumn) {
            return false;
        }

        $like = fn (string $s) => '%"'.addcslashes($s, '%_\\').'"%';
        $variants = [$path, str_replace('/', '\\/', $path)]; // JSON may escape slashes

        foreach (array_keys($uploadColumns) as $key) {
            [$table, $column] = explode('.', $key, 2);

            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            $references = DB::table($table)->where(function ($q) use ($table, $column, $path, $variants, $like) {
                $q->where("{$table}.{$column}", $path);
                foreach ($variants as $v) {
                    $q->orWhere("{$table}.{$column}", 'like', $like($v));
                }
            });

            // Can't attribute rows of this table to companies → any reference is foreign.
            if ($this->map->owns($table) && in_array('id', $this->map->columns($table), true)) {
                $references->whereNotIn("{$table}.id", $this->map->ownedQuery($table, $company->id)->select("{$table}.id"));
            }

            if ($references->exists()) {
                return false;
            }
        }

        return true;
    }

    /** Extract relative storage paths from a column value (string or JSON list). */
    protected function pathsIn(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $candidates = [$value];

        if (str_starts_with($value, '[') || str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $candidates = [];
                array_walk_recursive($decoded, function ($v) use (&$candidates) {
                    if (is_string($v)) {
                        $candidates[] = $v;
                    }
                });
            }
        }

        return array_values(array_filter(array_map([PathGuard::class, 'normalize'], $candidates)));
    }
}
