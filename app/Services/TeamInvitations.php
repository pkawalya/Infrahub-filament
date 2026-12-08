<?php

namespace App\Services;

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectInvitation;
use App\Models\User;
use App\Support\RecordUrl;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * THE way people are added to a company and its projects — used by the
 * Users page and every project's "Invite people" action.
 *
 *  - Email already has an account (in ANY company): they are added straight
 *    away — membership in this company with the chosen access level, plus
 *    the chosen projects — and notified. Their other companies are untouched.
 *  - New email: an account is created and they get a link to choose their
 *    own password (no passwords are ever emailed).
 *  - Seat limits count memberships; already-members are never re-charged.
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
     * @return array{added: list<string>, invited: list<string>, updated: list<string>, skipped: list<string>}
     */
    public function invite(Company $company, array $people, string $level, array $projects, User $inviter): array
    {
        $level = array_key_exists($level, CompanyMembership::LEVELS) ? $level : 'member';
        $projects = $this->ownProjects($company, $projects);
        $result = ['added' => [], 'invited' => [], 'updated' => [], 'skipped' => []];

        foreach ($people as $person) {
            $email = Str::lower(trim((string) ($person['email'] ?? '')));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result['skipped'][] = "{$email}: not a valid email address";

                continue;
            }

            $user = User::withTrashed()->where('email', $email)->first();

            if ($user?->trashed() || $user?->isSuperAdmin() || $user?->user_type === 'client') {
                $result['skipped'][] = "{$email}: this account can't be added here";

                continue;
            }

            $membership = $user ? $this->memberships->membership($user, $company->id) : null;
            $isNewMember = ! $membership || ! $membership->is_active;

            if ($isNewMember && ! $company->fresh()->canAddUser()) {
                $result['skipped'][] = "{$email}: your plan's user limit is reached";

                continue;
            }

            DB::transaction(function () use (&$user, $company, $level, $person, $email, $isNewMember, $projects, $inviter) {
                if (! $user) {
                    $user = User::create([
                        'name' => trim((string) ($person['name'] ?? '')) ?: Str::headline(Str::before($email, '@')),
                        'email' => $email,
                        'password' => Hash::make(Str::random(40)),
                        'company_id' => $company->id,
                        'user_type' => $level,
                        'is_active' => true,
                    ]); // UserObserver grants the membership
                } elseif ($isNewMember) {
                    $this->memberships->grant($user, $company, $level);
                }

                foreach ($projects as $projectId => $role) {
                    DB::table('cde_project_members')->updateOrInsert(
                        ['cde_project_id' => $projectId, 'user_id' => $user->id],
                        ['role' => $role, 'invited_by' => $inviter->id, 'updated_at' => now(), 'created_at' => now()]
                    );
                }
            });

            if ($user->wasRecentlyCreated) {
                $this->invitations->sendInvitation($user, null, $inviter->id);
                $result['invited'][] = $email;
            } else {
                $this->notifyAdded($user, $company, $projects, $inviter, $isNewMember);
                $result[$isNewMember ? 'added' : 'updated'][] = $email;
            }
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

    protected function notifyAdded(User $user, Company $company, array $projects, User $inviter, bool $newToCompany): void
    {
        $projectNames = CdeProject::withoutGlobalScopes()->whereIn('id', array_keys($projects))->pluck('name')->all();

        $body = $newToCompany
            ? "{$inviter->name} added you to {$company->name}"
            : "{$inviter->name} gave you access";
        if ($projectNames) {
            $body .= ' — '.implode(', ', $projectNames);
        }
        if ($newToCompany && (int) $user->company_id !== (int) $company->id) {
            $body .= '. Switch company from the top bar to open it.';
        }

        $url = count($projects) === 1 ? RecordUrl::module(array_key_first($projects), null) : url('/app');

        try {
            Notification::make()
                ->title($newToCompany ? "You've joined {$company->name}" : 'New project access')
                ->body($body)
                ->icon('heroicon-o-user-plus')
                ->actions([\Filament\Actions\Action::make('open')->label('Open')->url($url)])
                ->sendToDatabase($user);

            app(EmailService::class)->sendTo($user->email, 'project-invitation', [
                'recipient_name' => $user->name,
                'project_name' => $projectNames ? implode(', ', $projectNames) : $company->name,
                'inviter_name' => $inviter->name,
                'company_name' => $company->name,
                'role' => CompanyMembership::LEVELS[$this->memberships->membership($user, $company->id)->user_type ?? 'member'][0] ?? 'Member',
                'accept_url' => $url,
                'expires_at' => '—',
            ], $company->id);
        } catch (\Throwable $e) {
            Log::warning("TeamInvitations: notifying {$user->email} failed: {$e->getMessage()}");
        }
    }
}
