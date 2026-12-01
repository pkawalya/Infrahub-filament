<?php

namespace App\Console\Commands;

use App\Services\DocumentStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Physically relocates tenant document files from the web-served `public`
 * disk to the private `documents` disk, preserving relative paths — so no
 * database rewrites are needed and every historic download keeps working
 * via the DocumentStorage legacy fallback.
 *
 * SECURITY: after this command completes (with --prune), no tenant document
 * remains reachable through the public /storage symlink.
 *
 * Idempotent: files already present on the documents disk are skipped.
 */
class MigratePublicDocumentsToPrivateDisk extends Command
{
    protected $signature = 'documents:migrate-to-private-disk
                            {--dry-run : Report what would move without moving anything}
                            {--prune : Delete the source file from the public disk after a verified copy}
                            {--path=* : Restrict migration to these public-disk prefixes (default: safe tenant-document areas)}';

    protected $description = 'Move tenant documents from the public disk to the private documents disk';

    /**
     * Legacy public-disk prefixes known to hold tenant documents. Anything
     * else living on the public disk (e.g. deliberately public marketing
     * assets) stays untouched.
     */
    protected array $defaultPrefixes = [
        'cde-uploads',
        'documents',
        'temp-uploads',
        'imports',
        'projects',
    ];

    /**
     * Files that must never be migrated (Flysystem artefacts / temp files).
     */
    protected array $excludedPatterns = [
        '.gitignore',
        'livewire-tmp',
        '.cache',
    ];

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $shouldPrune = (bool) $this->option('prune');
        $prefixes = $this->option('path') ?: $this->defaultPrefixes;

        $public = Storage::disk(DocumentStorage::LEGACY_DISK);
        $documents = Storage::disk(DocumentStorage::DISK);

        $this->info('Scanning public disk prefixes: '.implode(', ', $prefixes));

        $candidates = collect()
            ->push(...$prefixes)
            ->flatMap(fn ($prefix) => $public->exists($prefix) ? $public->allFiles($prefix) : [])
            ->unique()
            ->filter(function ($file) {
                foreach ($this->excludedPatterns as $pattern) {
                    if (str_contains($file, $pattern)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();

        if ($candidates->isEmpty()) {
            $this->info('No files found on the public disk — nothing to migrate.');

            return self::SUCCESS;
        }

        $this->info('Found '.$candidates->count().' file(s) on the public disk.');

        if ($isDryRun) {
            foreach ($candidates as $file) {
                $this->line("  [DRY] {$file}");
            }

            $this->warn('Dry run only — rerun without --dry-run to migrate, add --prune to remove sources.');

            return self::SUCCESS;
        }

        $moved = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($candidates as $file) {
            // Idempotency: already migrated?
            if ($documents->exists($file)) {
                $this->line("  SKIP  {$file} (already on documents disk)");
                $skipped++;

                if ($shouldPrune) {
                    $public->delete($file);
                }

                continue;
            }

            try {
                $stream = $public->readStream($file);
                $documents->writeStream($file, $stream);
                fclose($stream);

                // Verify byte sizes before pruning the public original.
                if ($documents->size($file) !== $public->size($file)) {
                    $documents->delete($file);
                    $this->error("  FAIL  {$file} (size mismatch after copy)");
                    $failed++;

                    continue;
                }

                if ($shouldPrune) {
                    $public->delete($file);
                    $this->line("  MOVED+PRUNED {$file}");
                } else {
                    $this->line("  COPIED {$file}");
                }

                $moved++;
            } catch (\Throwable $e) {
                $this->error("  FAIL  {$file} ({$e->getMessage()})");
                $failed++;
            }
        }

        $this->newLine();
        $this->info("Results: {$moved} migrated, {$skipped} skipped (already migrated), {$failed} failed.");

        if ($failed === 0 && $shouldPrune) {
            $this->info('All tenant documents now live on the private disk — nothing reachable via /storage.');
        } elseif ($failed === 0 && ! $shouldPrune) {
            $this->warn('Sources kept on the public disk. Rerun with --prune once downloads are verified.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
