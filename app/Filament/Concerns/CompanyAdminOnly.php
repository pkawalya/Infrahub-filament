<?php

namespace App\Filament\Concerns;

/**
 * Company configuration / administration: company admins (and platform
 * super admins) only. People can belong to a company at a low level (e.g. a
 * consultant added as "member"), so these screens must never rely on
 * "is signed in to the company" alone.
 */
trait CompanyAdminOnly
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->company_id && $user->canManageCompany();
    }
}
