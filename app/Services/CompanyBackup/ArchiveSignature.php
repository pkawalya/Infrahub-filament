<?php

namespace App\Services\CompanyBackup;

/**
 * HMAC over the manifest (which itself carries a SHA-256 for every data
 * file and stored file). Only archives produced by this platform — signed
 * with its APP_KEY — can be restored, so an edited archive cannot be used
 * to write into another company or smuggle in arbitrary rows.
 */
class ArchiveSignature
{
    public static function sign(array $manifest): string
    {
        unset($manifest['signature']);

        return hash_hmac('sha256', self::canonical($manifest), self::key());
    }

    public static function valid(array $manifest): bool
    {
        return is_string($manifest['signature'] ?? null)
            && hash_equals(self::sign($manifest), $manifest['signature']);
    }

    protected static function canonical(array $data): string
    {
        $sort = function (array &$a) use (&$sort) {
            ksort($a);
            foreach ($a as &$v) {
                if (is_array($v)) {
                    $sort($v);
                }
            }
        };
        $sort($data);

        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected static function key(): string
    {
        $key = (string) config('app.key');

        return 'company-backup|'.(str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key);
    }
}
