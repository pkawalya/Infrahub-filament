<?php

namespace App\Http\Controllers;

use App\Models\CdeProject;
use App\Models\CompanyInvitation;
use App\Services\CompanyMembership;
use App\Services\TeamInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Existing accounts accept (or decline) an invitation to another company.
 * Viewing changes nothing; accepting is a POST by the invited person.
 */
class CompanyInvitationController extends Controller
{
    protected function find(string $token): CompanyInvitation
    {
        $invitation = CompanyInvitation::withoutGlobalScopes()->with(['inviter'])->where('token', $token)->first();

        // Wrong person or unknown token: same response (no probing).
        abort_unless($invitation && (int) $invitation->user_id === (int) auth()->id(), 404);

        return $invitation;
    }

    public function show(string $token): View
    {
        $invitation = $this->find($token);

        $company = \App\Models\Company::find($invitation->company_id);

        return view('invitations.company-accept', [
            'invitation' => $invitation,
            'company' => $company,
            'level' => CompanyMembership::levelLabel($invitation->level, $company),
            'projects' => CdeProject::withoutGlobalScopes()->whereIn('id', array_keys($invitation->projects ?? []))->pluck('name')->all(),
        ]);
    }

    public function accept(string $token, TeamInvitations $teams, CompanyMembership $memberships): RedirectResponse
    {
        $invitation = $this->find($token);

        if (! $teams->accept($invitation, auth()->user())) {
            return redirect()->route('company-invitation.show', $token)
                ->with('error', 'This invitation can no longer be accepted (it expired, was withdrawn, or the company has no free seats).');
        }

        $memberships->switchTo(auth()->user(), $invitation->company_id);

        return redirect('/app');
    }

    public function decline(string $token): RedirectResponse
    {
        $invitation = $this->find($token);
        if ($invitation->status === 'pending') {
            $invitation->update(['status' => 'revoked']);
        }

        return redirect('/app');
    }
}
