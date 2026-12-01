<?php

namespace App\Services\CompanyBackup;

/**
 * JSON-safe row encoding: binary (non-UTF-8) values are wrapped as
 * {"__b64": "..."} so they survive the round trip byte-for-byte.
 */
class RowCodec
{
    public static function encode(array $row): array
    {
        foreach ($row as $key => $value) {
            if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                $row[$key] = ['__b64' => base64_encode($value)];
            }
        }

        return $row;
    }

    public static function decode(array $row): array
    {
        foreach ($row as $key => $value) {
            if (is_array($value)) {
                $row[$key] = isset($value['__b64']) ? base64_decode($value['__b64']) : json_encode($value);
            }
        }

        return $row;
    }
}
