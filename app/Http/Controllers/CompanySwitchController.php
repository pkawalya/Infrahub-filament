<?php

namespace App\Http\Controllers;

use App\Services\CompanyMembership;
use Illuminate\Http\RedirectResponse;

class CompanySwitchController extends Controller
{
    /** Work in another company the signed-in person belongs to. */
    public function __invoke(int $company, CompanyMembership $memberships): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user && ! $user->isSuperAdmin(), 403);

        // Only companies they have an active membership in (else 404: no probing).
        abort_unless($memberships->switchTo($user, $company), 404);

        return redirect('/app')->with('status', 'Switched to '.$user->fresh()->company?->name);
    }
}
