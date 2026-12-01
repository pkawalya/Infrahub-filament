<?php

namespace App\Services\CompanyBackup;

/**
 * Normalises storage paths and rejects anything that could escape a disk
 * root (absolute paths, `..`, URLs, null bytes).
 */
class PathGuard
{
    public static function normalize(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $path = trim(str_replace('\\', '/', $path));

        if ($path === ''
            || str_contains($path, "\0")
            || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)
            || str_starts_with($path, '/')
            || preg_match('#^[a-z]:/#i', $path)
            || strlen($path) > 1024
            || ! str_contains($path, '.')   // stored uploads always have an extension
        ) {
            return null;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..' || $segment === '.' || $segment === '') {
                return null;
            }
        }

        return $path;
    }

    /** Is the (normalised) path inside one of the legacy shared upload folders? */
    public static function inSharedUploadDir(string $path): bool
    {
        foreach (config('company_backups.shared_upload_columns', []) as $dir) {
            if (str_starts_with($path, rtrim($dir, '/').'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * May a restore of $companyId write this path? Only inside its own
     * folder. Shared-folder files in older archives are skipped on restore
     * (they are never deleted, so the originals are still in place).
     */
    public static function restorableFor(string $path, int $companyId): bool
    {
        return str_starts_with($path, "companies/{$companyId}/");
    }
}
