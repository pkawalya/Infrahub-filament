<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * INFRAHUB DOCUMENT STORAGE — single gateway for tenant files.
 *
 * SECURITY CONTRACT
 * ─────────────────
 *  1. New uploads always land on the private `documents` disk — never
 *     on the web-served `public` disk.
 *  2. Files are served ONLY through authenticated, tenancy-checked callers
 *     that route through this service.
 *  3. Reads fall back to the legacy `public` disk so historic files remain
 *     downloadable until `documents:migrate-to-private-disk` physically
 *     relocates them (same relative path — no DB rewrites needed).
 *  4. Downloads STREAM (readStream) — never load whole files into memory,
 *     keeping 100 MB uploads safe on modest workers.
 */
class DocumentStorage
{
    /** Disk where all new tenant files are written. */
    public const DISK = 'documents';

    /** Historic disk kept as read-only fallback for pre-hardening files. */
    public const LEGACY_DISK = 'public';

    /** Chunk size (bytes) used when streaming file contents to the client. */
    protected const STREAM_CHUNK = 8192;

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /**
     * Only plain relative document paths are served: no traversal, no
     * absolute paths, and never internal areas that share the disk root
     * (temporary uploads, platform backups).
     */
    public static function guard(?string $path): ?string
    {
        $path = \App\Services\CompanyBackup\PathGuard::normalize($path);

        if ($path === null) {
            return null;
        }

        $internal = ['livewire-tmp/', 'tmp/', 'company-backups/', trim((string) config('backup.backup.name'), '/').'/'];

        foreach ($internal as $prefix) {
            if ($prefix !== '/' && str_starts_with($path, $prefix)) {
                return null;
            }
        }

        return $path;
    }

    /**
     * Does the file exist on the documents disk (or legacy public disk)?
     */
    public static function exists(?string $path): bool
    {
        $path = static::guard($path);

        if (blank($path)) {
            return false;
        }

        if (static::disk()->exists($path)) {
            return true;
        }

        return Storage::disk(self::LEGACY_DISK)->exists($path);
    }

    /**
     * Size of the stored file in bytes, or null when missing.
     */
    public static function size(?string $path): ?int
    {
        $path = static::guard($path);

        if (blank($path)) {
            return null;
        }

        if (static::disk()->exists($path)) {
            return (int) static::disk()->size($path);
        }

        $legacy = Storage::disk(self::LEGACY_DISK);

        if ($legacy->exists($path)) {
            return (int) $legacy->size($path);
        }

        return null;
    }

    /**
     * MIME type of the stored file, or null when unknown.
     */
    public static function mimeType(?string $path): ?string
    {
        $path = static::guard($path);

        if (blank($path) || ! static::exists($path)) {
            return null;
        }

        try {
            if (static::disk()->exists($path)) {
                return static::disk()->mimeType($path) ?: null;
            }

            return Storage::disk(self::LEGACY_DISK)->mimeType($path) ?: null;
        } catch (\Throwable) {
            return 'application/octet-stream';
        }
    }

    /**
     * Absolute filesystem path for the stored file, when the backing disk
     * is local. Returns null for cloud-backed disks — callers must then
     * stream via `streamDownload()` instead of direct file handles.
     */
    public static function absolutePath(?string $path): ?string
    {
        $path = static::guard($path);

        if (blank($path)) {
            return null;
        }

        $documents = static::disk();

        if ($documents instanceof FilesystemAdapter && $documents->exists($path)) {
            return $documents->path($path);
        }

        $legacy = Storage::disk(self::LEGACY_DISK);

        if ($legacy instanceof FilesystemAdapter && $legacy->exists($path)) {
            return $legacy->path($path);
        }

        return null;
    }

    /**
     * Memory-safe streamed download response. Falls back to the legacy
     * public disk transparently so no historic link breaks.
     */
    public static function streamDownload(?string $path, string $filename, ?string $mimeType = null): StreamedResponse
    {
        $path = static::guard($path);

        $mimeType ??= static::mimeType($path) ?? 'application/octet-stream';

        return response()->streamDownload(
            function () use ($path) {
                $stream = static::readStream($path);

                if ($stream === null) {
                    return;
                }

                // Stream in fixed-size chunks so peak memory stays flat.
                while (! feof($stream)) {
                    echo fread($stream, static::STREAM_CHUNK);
                    flush();
                }

                fclose($stream);
            },
            $filename,
            [
                'Content-Type' => $mimeType,
                'Content-Length' => (string) (static::size($path) ?? 0),
            ],
        );
    }

    /**
     * Read-stream for the stored file (documents disk first, legacy fallback).
     */
    public static function readStream(?string $path)
    {
        $path = static::guard($path);

        if (blank($path)) {
            return null;
        }

        $documents = static::disk();

        if ($documents->exists($path)) {
            return $documents->readStream($path);
        }

        $legacy = Storage::disk(self::LEGACY_DISK);

        if ($legacy->exists($path)) {
            return $legacy->readStream($path);
        }

        return null;
    }

    /**
     * Remove a file from whichever disk holds it. Used by delete flows.
     */
    public static function delete(?string $path): void
    {
        $path = static::guard($path);

        if (blank($path)) {
            return;
        }

        if (static::disk()->exists($path)) {
            static::disk()->delete($path);

            return;
        }

        $legacy = Storage::disk(self::LEGACY_DISK);

        if ($legacy->exists($path)) {
            $legacy->delete($path);
        }
    }
}
