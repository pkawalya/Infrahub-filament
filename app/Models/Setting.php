<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value settings: platform-wide (user_id null) and per user.
 *
 * Read on nearly every request (UI preferences, security toggles), so all
 * of a user's settings and all global settings are loaded as one map each,
 * cached across requests and memoised within the request. Every write path
 * clears the relevant cache.
 */
class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'user_id'];

    protected const CACHE_TTL = 86400;

    protected static function booted(): void
    {
        // Covers writes that bypass setValue()/setUserValue().
        static::saved(fn (Setting $s) => static::forget($s->user_id));
        static::deleted(fn (Setting $s) => static::forget($s->user_id));
    }

    public static function getUserValue(string $key, mixed $default = null, ?int $userId = null): mixed
    {
        $userId = $userId ?? auth()->id();

        if ($userId) {
            $value = static::userMap($userId)[$key] ?? null;
            if ($value !== null) {
                return $value;
            }
        }

        return static::globalMap()[$key] ?? $default;
    }

    public static function setUserValue(string $key, mixed $value, ?string $group = null, ?int $userId = null): void
    {
        $userId = $userId ?? auth()->id();

        static::query()->updateOrCreate(
            ['key' => $key, 'user_id' => $userId],
            ['group' => $group, 'value' => is_scalar($value) ? (string) $value : json_encode($value)],
        );

        static::forget($userId);
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return static::globalMap()[$key] ?? $default;
    }

    public static function setValue(string $key, mixed $value, ?string $group = null): void
    {
        static::query()->updateOrCreate(
            ['key' => $key, 'user_id' => null],
            ['group' => $group, 'value' => is_scalar($value) ? (string) $value : json_encode($value)],
        );

        static::forget(null);
    }

    // ─── Cache ──────────────────────────────────────────────────────

    /** @return array<string, string|null> */
    protected static function globalMap(): array
    {
        return once(fn () => static::loadCached('settings:global', fn () => static::query()->whereNull('user_id')->pluck('value', 'key')->all()));
    }

    /** @return array<string, string|null> */
    protected static function userMap(int $userId): array
    {
        return once(fn () => static::loadCached("settings:user:{$userId}", fn () => static::query()->where('user_id', $userId)->pluck('value', 'key')->all()));
    }

    /** Settings must never take a page down: fall back to defaults if storage is unavailable. */
    protected static function loadCached(string $cacheKey, \Closure $query): array
    {
        try {
            return Cache::remember($cacheKey, static::CACHE_TTL, $query);
        } catch (\Throwable) {
            return [];
        }
    }

    protected static function forget(?int $userId): void
    {
        Cache::forget($userId ? "settings:user:{$userId}" : 'settings:global');
        \Illuminate\Support\Once::flush();
    }
}
