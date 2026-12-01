<?php

namespace App\Services\CompanyBackup;

use App\Models\Company;
use App\Models\CompanyBackup;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use ZipArchive;

/**
 * Rolls one company back to a backup archive.
 *
 * Guarantees:
 *  - Only a signed archive for THIS company, from this or an older schema,
 *    is accepted; every data file and stored file is checksum-verified
 *    before anything is touched.
 *  - A pre-restore safety backup is taken first; if it fails, nothing changes.
 *  - Database changes happen in ONE transaction: the company's current rows
 *    are deleted and the archived rows re-inserted with their original IDs
 *    (so every link between records survives). Any error rolls back fully.
 *  - Other companies' rows are never read or written: deletes go through
 *    TenantDataMap ownership queries, inserted direct rows must carry this
 *    company_id, and row counts are re-checked before commit.
 *  - Users are never deleted or overwritten. Users missing since the backup
 *    are recreated INACTIVE with a random password (admin re-activates).
 *  - Billing, entitlements, invitations, share links and audit logs are
 *    excluded (config/company_backups.php) and keep their live state.
 *  - Files: only paths under companies/{id}/ are written. Shared-folder
 *    files in pre-relocation archives are skipped (originals are kept).
 */
class CompanyRestoreService
{
    public function __construct(
        protected TenantDataMap $map,
        protected CompanyBackupService $backups,
    ) {}

    public static function lockKey(int $companyId): string
    {
        return "company:{$companyId}:restoring";
    }

    public static function isRestoring(?int $companyId): bool
    {
        return $companyId !== null && Cache::has(self::lockKey($companyId));
    }

    /**
     * @return array{tables: array<string, int>, users_recreated: int, users_skipped: list<string>, files_written: int, files_kept: int, warnings: list<string>, safety_backup_id: int}
     */
    public function restore(CompanyBackup $backup, ?int $userId = null): array
    {
        $company = Company::findOrFail($backup->company_id);

        $lock = Cache::lock("company-restore-lock:{$company->id}", 7200);
        if (! $lock->get()) {
            throw new RestoreException('Another backup restore is already running for this company.');
        }

        $workDir = storage_path('app/tmp/company-restore-'.Str::uuid());
        $zip = null;

        try {
            $zipPath = $this->localArchive($backup, $workDir);
            [$zip, $manifest] = $this->open($zipPath, $company);

            $backup->update(['status' => CompanyBackup::STATUS_RESTORING, 'error' => null]);
            Cache::put(self::lockKey($company->id), true, now()->addHours(2));

            // Safety net first — abort if we cannot snapshot the current state.
            $safety = $this->backups->create($company, CompanyBackup::TYPE_PRE_RESTORE, $userId);

            $report = $this->restoreDatabase($zip, $manifest, $company);
            [$report['files_written'], $report['files_kept']] = $this->restoreFiles($zip, $manifest, $company);
            $report['safety_backup_id'] = $safety->id;

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Cache::forget("company:{$company->id}:storage_bytes");

            $backup->update([
                'status' => CompanyBackup::STATUS_RESTORED,
                'restored_at' => now(),
                'restored_by' => $userId,
                'summary' => array_merge($backup->summary ?? [], ['last_restore' => $report]),
            ]);

            return $report;
        } catch (\Throwable $e) {
            $backup->update([
                'status' => $backup->restored_at ? CompanyBackup::STATUS_RESTORED : CompanyBackup::STATUS_COMPLETED,
                'error' => 'Restore failed: '.Str::limit($e->getMessage(), 1500),
            ]);

            throw $e instanceof RestoreException ? $e : new RestoreException('Restore failed and was rolled back: '.$e->getMessage(), 0, $e);
        } finally {
            $zip?->close();
            Cache::forget(self::lockKey($company->id));
            $lock->release();
            File::deleteDirectory($workDir);
        }
    }

    /**
     * Open and fully verify an archive for $company.
     *
     * @return array{0: ZipArchive, 1: array}
     */
    public function open(string $zipPath, Company $company): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RestoreException('The file is not a valid backup archive.');
        }

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);

        if (! is_array($manifest) || ($manifest['format'] ?? null) !== CompanyBackupService::FORMAT) {
            throw new RestoreException('The file is not an InfraHub company backup.');
        }

        if ((int) ($manifest['format_version'] ?? 0) > CompanyBackupService::FORMAT_VERSION) {
            throw new RestoreException('This backup was made by a newer version of InfraHub.');
        }

        if (! ArchiveSignature::valid($manifest)) {
            throw new RestoreException('The backup signature is invalid — the file was modified or made on another installation.');
        }

        if ((int) $manifest['company_id'] !== (int) $company->id) {
            throw new RestoreException('This backup belongs to a different company.');
        }

        if ($manifest['schema_migration'] && ! DB::table('migrations')->where('migration', $manifest['schema_migration'])->exists()) {
            throw new RestoreException('This backup was made by a newer version of InfraHub and cannot be restored here.');
        }

        foreach ($manifest['tables'] as $table => $meta) {
            if (! preg_match('/^[a-z0-9_]+$/', $table) || $this->hashEntry($zip, "data/{$table}.jsonl") !== $meta['sha256']) {
                throw new RestoreException("Backup data for [{$table}] is damaged.");
            }
        }

        $disks = config('company_backups.file_disks', []);
        foreach ($manifest['files'] as $file) {
            if (! in_array($file['disk'], $disks, true)
                || PathGuard::normalize($file['path']) !== $file['path']
                || (! PathGuard::restorableFor($file['path'], (int) $company->id) && ! PathGuard::inSharedUploadDir($file['path']))) {
                throw new RestoreException('The backup contains an invalid file path.');
            }
            if ($this->hashEntry($zip, "files/{$file['disk']}/{$file['path']}") !== $file['sha256']) {
                throw new RestoreException("Backup file [{$file['path']}] is damaged.");
            }
        }

        return [$zip, $manifest];
    }

    // ─── Database ───────────────────────────────────────────────────

    protected function restoreDatabase(ZipArchive $zip, array $manifest, Company $company): array
    {
        $report = ['tables' => [], 'users_recreated' => 0, 'users_skipped' => [], 'warnings' => []];

        foreach (array_keys($manifest['tables']) as $table) {
            if ($table !== 'users' && ! $this->map->owns($table)) {
                $report['warnings'][] = "Skipped [{$table}]: no longer part of company data.";
            }
        }

        DB::transaction(function () use ($zip, $manifest, $company, &$report) {
            Schema::disableForeignKeyConstraints();

            try {
                // 1. Remove the company's current rows (children first).
                foreach ($this->map->deleteOrder() as $table) {
                    $this->map->ownedQuery($table, $company->id)->delete();
                }

                // 2. Users: insert-only.
                if (isset($manifest['tables']['users'])) {
                    $this->restoreUsers($zip, $company, $report);
                }

                // 3. Re-insert archived rows (parents first).
                foreach ($this->map->insertOrder() as $table) {
                    if (! isset($manifest['tables'][$table])) {
                        continue;
                    }

                    $inserted = $this->insertTable($zip, $table, $company);
                    $report['tables'][$table] = $inserted;

                    // Integrity: every inserted row must be attributable to
                    // this company. A mismatch means a cross-tenant write.
                    $owned = $this->map->ownedQuery($table, $company->id)->count();
                    if ($owned !== $inserted && ! $this->ownedOnlyViaUsers($table)) {
                        throw new RestoreException("Integrity check failed for [{$table}] ({$inserted} restored, {$owned} attributable).");
                    }
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });

        return $report;
    }

    protected function insertTable(ZipArchive $zip, string $table, Company $company): int
    {
        $columns = array_flip($this->map->columns($table));
        $direct = $this->map->tables()[$table]['direct'];
        $count = 0;
        $batch = [];

        foreach ($this->rows($zip, $table) as $row) {
            $row = array_intersect_key($row, $columns);

            if ($direct && (int) ($row['company_id'] ?? 0) !== (int) $company->id) {
                throw new RestoreException("Row in [{$table}] does not belong to this company.");
            }

            $batch[] = $row;
            $count++;

            if (count($batch) >= 500) {
                $this->insertBatch($table, $batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->insertBatch($table, $batch);
        }

        return $count;
    }

    /** Rows in a batch can have different column sets after schema changes. */
    protected function insertBatch(string $table, array $rows): void
    {
        $groups = [];
        foreach ($rows as $row) {
            $keys = array_keys($row);
            sort($keys);
            $groups[implode(',', $keys)][] = $row;
        }

        foreach ($groups as $group) {
            DB::table($table)->insert($group);
        }
    }

    protected function restoreUsers(ZipArchive $zip, Company $company, array &$report): void
    {
        $columns = array_flip($this->map->columns('users'));
        $secrets = array_flip(config('company_backups.user_secret_columns', []));

        foreach ($this->rows($zip, 'users') as $row) {
            if ((int) ($row['company_id'] ?? 0) !== (int) $company->id || ($row['user_type'] ?? null) === 'super_admin') {
                throw new RestoreException('The backup contains a user from another company.');
            }

            if (DB::table('users')->where('id', $row['id'])->exists()) {
                continue; // existing account (active, disabled or soft-deleted) — leave as is
            }

            if (DB::table('users')->where('email', $row['email'])->exists()) {
                $report['users_skipped'][] = $row['email'];

                continue;
            }

            $row = array_diff_key(array_intersect_key($row, $columns), $secrets);
            $row['password'] = Hash::make(Str::random(48));
            $row['is_active'] = false;
            if (isset($columns['must_change_password'])) {
                $row['must_change_password'] = true;
            }

            DB::table('users')->insert($row);
            $report['users_recreated']++;
        }
    }

    /** Tables owned only through users may legitimately lose rows of skipped users. */
    protected function ownedOnlyViaUsers(string $table): bool
    {
        $node = $this->map->tables()[$table];

        return ! $node['direct'] && collect($node['edges'])->every(fn ($e) => $e['parent'] === 'users');
    }

    /** @return \Generator<array> */
    protected function rows(ZipArchive $zip, string $table): \Generator
    {
        $stream = $zip->getStream("data/{$table}.jsonl");
        if ($stream === false) {
            throw new RestoreException("Backup data for [{$table}] is missing.");
        }

        try {
            while (($line = fgets($stream)) !== false) {
                $line = trim($line);
                if ($line !== '') {
                    yield RowCodec::decode(json_decode($line, true, 512, JSON_THROW_ON_ERROR));
                }
            }
        } finally {
            fclose($stream);
        }
    }

    // ─── Files ──────────────────────────────────────────────────────

    /** @return array{0: int, 1: int} [written, kept] */
    protected function restoreFiles(ZipArchive $zip, array $manifest, Company $company): array
    {
        $written = 0;
        $kept = 0;

        foreach ($manifest['files'] as $file) {
            $disk = Storage::disk($file['disk']);

            // Only the company's own folder is ever written. Shared-folder
            // files in older archives are skipped (originals are never deleted).
            if (! PathGuard::restorableFor($file['path'], (int) $company->id)) {
                $kept++;

                continue;
            }

            $stream = $zip->getStream("files/{$file['disk']}/{$file['path']}");
            $disk->writeStream($file['path'], $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $written++;
        }

        return [$written, $kept];
    }

    // ─── Helpers ────────────────────────────────────────────────────

    protected function hashEntry(ZipArchive $zip, string $name): ?string
    {
        $stream = $zip->getStream($name);
        if ($stream === false) {
            return null;
        }

        $ctx = hash_init('sha256');
        hash_update_stream($ctx, $stream);
        fclose($stream);

        return hash_final($ctx);
    }

    protected function localArchive(CompanyBackup $backup, string $workDir): string
    {
        if (! $backup->path || ! Storage::disk($backup->disk)->exists($backup->path)) {
            throw new RestoreException('The backup archive file no longer exists.');
        }

        $storage = Storage::disk($backup->disk);

        if ($storage instanceof FilesystemAdapter && config("filesystems.disks.{$backup->disk}.driver") === 'local') {
            return $storage->path($backup->path);
        }

        File::ensureDirectoryExists($workDir);
        $target = $workDir.'/archive.zip';
        $in = $storage->readStream($backup->path);
        $out = fopen($target, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $target;
    }
}
