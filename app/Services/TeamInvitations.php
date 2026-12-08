<?php

namespace App\Services;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\ProjectInvitation;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * THE way people are added to a company and its projects — used by the
 * Users page and every project's "Invite people" action.
 *
 *  - Already a member of this company: the chosen projects are added.
 *  - Account in another company: they get an invitation to ACCEPT (email +
 *    in-app). Nobody joins a company without consent.
 *  - New email: an account is created and they get a link to choose their
 *    own password (no passwords are ever emailed).
 *  - The result never reveals whether an email has an InfraHub account.
 *  - Seat limits count memberships, checked when inviting and on accept.
 */
class TeamInvitations
{
    public function __construct(
        protected CompanyMembership $memberships,
        protected InvitationService $invitations,
    ) {}

    /**
     * @param  list<array{email: string, name?: ?string}>  $people
     * @param  array<int, string>  $projects  project id => project role
     * @return array{sent: list<string>, updated: list<string>, skipped: list<string>}
     */
    public function invite(Company $company, array $people, string $level, array $projects, User $inviter): array
    {
        $level = array_key_exists($level, CompanyMembership::LEVELS) ? $level : 'member';
        $projects = $this->ownProjects($company, $projects);
        $result = ['sent' => [], 'updated' => [], 'skipped' => []];

        foreach ($people as $person) {
            $email = Str::lower(trim((string) ($person['email'] ?? '')));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result['skipped'][] = "{$email}: not a valid email address";

                continue;
            }

            $user = User::withTrashed()->where('email', $email)->first();

            // Accounts that can't join (platform staff, clients):
            // report exactly like a sent invitation — no account enumeration.
            if ($user?->isSuperAdmin() || $user?->user_type === 'client') {
                Log::info("TeamInvitations: {$email} not invitable (kind of account); reported as sent");
                $result['sent'][] = $email;

                continue;
            }

            // Re-inviting a previously soft-deleted user restores their account
            // (subject to seat limits) and dispatches a fresh invitation.
            if ($user?->trashed()) {
                if (! $company->fresh()->canAddUser()) {
                    $result['skipped'][] = "{$email}: your plan's user limit is reached";

                    continue;
                }

                $user->restore();

                if ((int) $user->company_id === (int) $company->id) {
                    $user->forceFill([
                        'user_type' => $level,
                        'is_active' => true,
                    ])->save();
                    $this->memberships->grant($user, $company, $level);
                    $this->addToProjects($user, $projects, $inviter);
                    $this->invitations->sendInvitation($user, null, $inviter->id);
                    $result['sent'][] = $email;

                    continue;
                }
            }

            $membership = $user ? $this->memberships->membership($user, $company->id) : null;
            $isMember = $membership && $membership->is_active;

            if (! $isMember && ! $company->fresh()->canAddUser()) {
                $result['skipped'][] = "{$email}: your plan's user limit is reached";

                continue;
            }

            if ($isMember) {
                $this->addToProjects($user, $projects, $inviter);

                // If the member has never signed in yet, resend their onboarding invitation
                if ($user->last_login_at === null && $user->user_type !== 'client' && ! $user->isSuperAdmin()) {
                    $this->invitations->sendInvitation($user, null, $inviter->id);
                    $result['sent'][] = $email;
                } else {
                    $result['updated'][] = $email;
                }

                continue;
            }

            if ($user) {
                // Existing account elsewhere: ask, don't add.
                $this->sendCompanyInvitation($user, $company, $level, $projects, $inviter);
                $result['sent'][] = $email;

                continue;
            }

            // New person: account + set-your-password link.
            DB::transaction(function () use (&$user, $company, $level, $person, $email, $projects, $inviter) {
                $user = User::create([
                    'name' => trim((string) ($person['name'] ?? '')) ?: Str::headline(Str::before($email, '@')),
                    'email' => $email,
                    'password' => Hash::make(Str::random(40)),
                    'company_id' => $company->id,
                    'user_type' => $level,
                    'is_active' => true,
                ]); // UserObserver grants the membership
                $this->addToProjects($user, $projects, $inviter);
            });
            $this->invitations->sendInvitation($user, null, $inviter->id);
            $result['sent'][] = $email;
        }

        return $result;
    }

    /** Project ids => role, keeping only this company's projects and known roles. */
    protected function ownProjects(Company $company, array $projects): array
    {
        $ids = CdeProject::withoutGlobalScopes()->where('company_id', $company->id)
            ->whereIn('id', array_keys($projects))->pluck('id')->all();

        return collect($projects)
            ->only($ids)
            ->map(fn ($role) => array_key_exists($role, ProjectInvitation::$roles) ? $role : 'member')
            ->all();
    }

    /** Accept an invitation (signed in as the invited person). */
    public function accept(CompanyInvitation $invitation, User $user): bool
    {
        if (! $invitation->isPending() || (int) $invitation->user_id !== (int) $user->id) {
            return false;
        }

        $company = Company::find($invitation->company_id);
        $membership = $this->memberships->membership($user, $invitation->company_id);
        $isMember = $membership && $membership->is_active;

        if (! $company?->is_active || (! $isMember && ! $company->canAddUser())) {
            return false;
        }

        // The invitation is only as good as the inviter's authority TODAY: if
        // they left the company or lost the right to grant this level, refuse.
        if (! $this->inviterMayStillGrant($invitation)) {
            $invitation->update(['status' => 'revoked']);

            return false;
        }

        DB::transaction(function () use ($invitation, $user, $isMember) {
            if (! $isMember) {
                // Exactly the roles of the invited level — nothing carried over.
                $this->memberships->grant($user, $invitation->company_id, $invitation->level,
                    $this->memberships->rolesForLevel($invitation->level, $invitation->company_id, []));
            }
            $inviter = User::find($invitation->invited_by) ?? $user;
            $this->addToProjects($user, $this->ownProjects(Company::find($invitation->company_id), $invitation->projects ?? []), $inviter);
            $invitation->update(['status' => 'accepted', 'accepted_at' => now()]);
        });

        return true;
    }

    /**
     * Company admins may grant any level; managers and project managers only
     * Member / Field-technician (project managers: for projects they manage).
     */
    protected function inviterMayStillGrant(CompanyInvitation $invitation): bool
    {
        $inviter = User::find($invitation->invited_by);
        $membership = $inviter ? $this->memberships->membership($inviter, $invitation->company_id) : null;

        if (! $inviter?->is_active || ! $membership?->is_active) {
            return false;
        }

        $lowLevel = in_array($invitation->level, ['member', 'technician'], true);

        if ($membership->user_type === 'company_admin') {
            return true;
        }
        if ($membership->user_type === 'manager') {
            return $lowLevel;
        }

        // A project's own manager may invite to the projects they still manage.
        $projectIds = array_keys($invitation->projects ?? []);

        return $lowLevel && $projectIds !== []
            && CdeProject::withoutGlobalScopes()->whereIn('id', $projectIds)->where('manager_id', $inviter->id)->count() === count($projectIds);
    }

    protected function addToProjects(User $user, array $projects, User $inviter): void
    {
        foreach ($projects as $projectId => $role) {
            DB::table('cde_project_members')->updateOrInsert(
                ['cde_project_id' => $projectId, 'user_id' => $user->id],
                ['role' => $role, 'invited_by' => $inviter->id, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    protected function sendCompanyInvitation(User $user, Company $company, string $level, array $projects, User $inviter): void
    {
        CompanyInvitation::withoutGlobalScopes()
            ->where('company_id', $company->id)->where('user_id', $user->id)->where('status', 'pending')
            ->update(['status' => 'revoked']);

        $invitation = CompanyInvitation::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'level' => $level,
            'projects' => $projects,
            'token' => CompanyInvitation::newToken(),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays(14),
        ]);

        $projectNames = CdeProject::withoutGlobalScopes()->whereIn('id', array_keys($projects))->pluck('name')->all();
        $what = $company->name.($projectNames ? ' — '.implode(', ', $projectNames) : '');

        try {
            Notification::make()
                ->title("{$inviter->name} invited you to {$company->name}")
                ->body('Accept to get access to '.$what.'. Your other companies are not affected.')
                ->icon('heroicon-o-user-plus')
                ->actions([\Filament\Actions\Action::make('accept')->label('View invitation')->url($invitation->acceptUrl())])
                ->sendToDatabase($user);

            $sent = app(EmailService::class)->sendTo($user->email, 'project-invitation', [
                'recipient_name' => $user->name,
                'project_name' => $projectNames ? implode(', ', $projectNames) : $company->name,
                'inviter_name' => $inviter->name,
                'company_name' => $company->name,
                'role' => CompanyMembership::LEVELS[$level][0] ?? 'Member',
                'accept_url' => $invitation->acceptUrl(),
                'expires_at' => $invitation->expires_at->format('M d, Y'),
            ], $company->id);

            if (! $sent) {
                $acceptUrl = $invitation->acceptUrl();
                \Illuminate\Support\Facades\Mail::html(
                    '<p>Hi '.e($user->name).',</p>'
                    .'<p><strong>'.e($inviter->name).'</strong> invited you to join <strong>'.e($what).'</strong> on InfraHub.</p>'
                    .'<p><a href="'.e($acceptUrl).'" style="display:inline-block;padding:10px 18px;background:#1d4ed8;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">Accept Invitation</a></p>'
                    .'<p>This invitation expires on '.e($invitation->expires_at->format('M d, Y')).'.</p>',
                    fn ($m) => $m->to($user->email)->subject("{$inviter->name} invited you to {$company->name} on InfraHub")
                );
            }

            Log::info("TeamInvitations: Dispatched company invitation email to {$user->email}", [
                'company_id' => $company->id,
                'invitation_id' => $invitation->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning("TeamInvitations: inviting {$user->email} failed: {$e->getMessage()}");
        }
    }
}
