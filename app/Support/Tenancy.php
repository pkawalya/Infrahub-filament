<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Central tenancy resolution.
 *
 * Resolves "who is the acting tenant user" across every authentication
 * context:
 *  - Panel/web sessions        → default `web` guard
 *  - REST API (Bearer tokens)  → Sanctum guard (auth:sanctum)
 *
 * Used by Models\Concerns\BelongsToCompany so its global company scope
 * protects data in BOTH the Filament panels and the token-authenticated
 * API (previously API requests silently bypassed the scope, because
 * `auth()->check()` only consults the session guard).
 *
 * Console, queue and scheduler contexts resolve no user — global scopes
 * stay inactive there, which keeps jobs and artisan flows working.
 */
class Tenancy
{
    /**
     * The acting user, resolving web sessions first, then Sanctum API
     * tokens. Returns null in console/queue/unauthenticated contexts.
     */
    public static function currentUser(): ?User
    {
        if (! app()->bound('auth')) {
            return null;
        }

        // Panel requests (session-based).
        $user = Auth::user();

        if ($user instanceof User) {
            return $user;
        }

        // API requests authenticated with a Bearer token.
        try {
            $tokenUser = Auth::guard('sanctum')->user();
        } catch (\Throwable) {
            $tokenUser = null;
        }

        return $tokenUser instanceof User ? $tokenUser : null;
    }
}
