<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserInvitation;
use App\Services\InvitationService;
use App\Services\ModuleNotificationService;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class InvitationController extends Controller
{
    /**
     * Show the invitation acceptance page.
     */
    public function accept(string $token)
    {
        $invitation = UserInvitation::findByToken($token);

        if (! $invitation?->user?->is_active) {
            return $this->unusable($token);
        }

        return view('invitations.accept', [
            'invitation' => $invitation,
            'user' => $invitation->user,
            'company' => $invitation->company,
        ]);
    }

    /**
     * Process the invitation acceptance — user sets their own password and is signed in.
     */
    public function confirm(Request $request, string $token)
    {
        $invitation = UserInvitation::findByToken($token);
        $user = $invitation?->user;

        if (! $user?->is_active) {
            return redirect()->route('invitation.accept', $token);
        }

        // Validate the password
        $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        // Accept the invitation (marks email as verified)
        $invitation->accept();

        // Set the user's password and clear must_change_password
        $user->update([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        app(ModuleNotificationService::class)->notify('invitation-accepted', [User::withoutGlobalScopes()->find($invitation->invited_by)], [
            'person' => $user->name, 'company' => $invitation->company?->name ?? '',
        ], \App\Support\RecordUrl::dashboard(), $invitation->company_id);

        $panel = Filament::getPanel(match ($user->user_type) {
            'super_admin' => 'admin',
            'client' => 'client',
            default => 'app',
        });

        // The link came to their inbox, which is what the emailed sign-in code proves too:
        // no need to type the new password again. Platform administrators still sign in.
        if (! $user->isSuperAdmin() && $user->canAccessPanel($panel)) {
            $request->session()->invalidate();
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return redirect($panel->getUrl() ?? '/'.$panel->getPath());
        }

        return redirect('/'.$panel->getPath().'/login')
            ->with('status', 'Your password has been set! Please log in to get started.');
    }

    /** "Send me a new link", for the holder of an old one. It goes to the invited address only. */
    public function renew(string $token, InvitationService $invitations)
    {
        $old = UserInvitation::withoutGlobalScope('company')->where('token', $token)->first();

        if ($old?->stillWanted()) {
            $recent = UserInvitation::withoutGlobalScope('company')->where('user_id', $old->user_id)->valid()
                ->where('created_at', '>', now()->subMinutes(10))->exists();
            if (! $recent) {
                $invitations->sendInvitation($old->user, null, $old->invited_by);
            }
        }

        return redirect()->route('invitation.accept', $token)->with('renewed', true);
    }

    protected function unusable(string $token)
    {
        $old = UserInvitation::withoutGlobalScope('company')->where('token', $token)->first();

        return response()->view('invitations.invalid', [
            'token' => $token,
            'joined' => (bool) $old?->user?->hasJoined(),
            'canRenew' => (bool) $old?->stillWanted(),
        ]);
    }
}
