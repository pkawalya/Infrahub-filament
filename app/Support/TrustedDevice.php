<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cookie;

/**
 * "Don't ask for a code on this device": a signed cookie for one person, good
 * for 30 days and only until their password, email or code settings change. Never for platform
 * administrators.
 */
class TrustedDevice
{
    public const DAYS = 30;

    public static function remember(User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }
        $until = now()->addDays(self::DAYS)->timestamp;
        Cookie::queue(Cookie::make(self::name($user), $until.'|'.self::sign($user, $until), self::DAYS * 24 * 60, secure: config('session.secure') ?? request()->isSecure(), httpOnly: true, sameSite: 'lax'));
    }

    public static function trusts(User $user): bool
    {
        [$until, $signature] = array_pad(explode('|', (string) request()->cookie(self::name($user)), 2), 2, '');

        return ! $user->isSuperAdmin() && (int) $until > now()->timestamp && hash_equals(self::sign($user, (int) $until), $signature);
    }

    public static function name(User $user): string
    {
        return 'trusted_device_'.$user->id;
    }

    private static function sign(User $user, int $until): string
    {
        return hash_hmac('sha256', "trusted-device|{$user->id}|{$until}|{$user->password}|{$user->email}|".(int) $user->has_email_authentication.(int) $user->bypass_2fa, (string) config('app.key'));
    }
}
