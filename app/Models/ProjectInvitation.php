<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProjectInvitation extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'invited_by',
        'email',
        'name',
        'role',
        'token',
        'status',
        'accepted_at',
        'expires_at',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public static array $roles = [
        'member' => 'Team Member',
        'engineer' => 'Engineer',
        'supervisor' => 'Site Supervisor',
        'viewer' => 'Viewer (Read Only)',
        'client' => 'Client (Project Visibility)',
    ];

    public static array $statuses = [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'expired' => 'Expired',
        'revoked' => 'Revoked',
    ];

    // ── Relationships ───────────────────────────────────────

    public function project(): BelongsTo
    {
        // The invitation token is the authorization: the invitee may be signed
        // in to a different company and must still see what they're joining.
        return $this->belongsTo(CdeProject::class, 'cde_project_id')->withoutGlobalScope('company');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    // ── Factory ─────────────────────────────────────────────

    /**
     * Create a new invitation for an email to join a project.
     */
    public static function createInvitation(
        int $companyId,
        int $projectId,
        string $email,
        string $role = 'member',
        ?string $name = null,
        ?int $invitedBy = null,
    ): self {
        // Revoke any existing pending invite for same email + project
        static::where('cde_project_id', $projectId)
            ->where('email', $email)
            ->where('status', 'pending')
            ->update(['status' => 'revoked']);

        return static::create([
            'company_id' => $companyId,
            'cde_project_id' => $projectId,
            'email' => strtolower(trim($email)),
            'name' => $name,
            'role' => $role,
            'invited_by' => $invitedBy,
            'token' => Str::random(64),
            'status' => 'pending',
            'expires_at' => now()->addDays(\App\Services\InvitationService::EXPIRY_DAYS),
        ]);
    }

    // ── Helpers ──────────────────────────────────────────────

    /**
     * Check if this invitation is still valid to accept.
     */
    public function isValid(): bool
    {
        return $this->status === 'pending'
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Accept this invitation and add the user to the project.
     */
    public function accept(User $user): bool
    {
        if (! $this->isValid()) {
            return false;
        }

        // The project lives in the inviting company: make sure the person is a
        // member there (keeps any level they already have), or they could
        // never open the project.
        if ($user->user_type !== 'client') {
            $memberships = app(\App\Services\CompanyMembership::class);
            $current = $memberships->membership($user, $this->company_id);

            if (! $current || ! $current->is_active) {
                // Joining (or re-joining) through a project invite: lowest
                // level, and only if the company has a free seat — never
                // restore a level from before a removal.
                if (! \App\Models\Company::find($this->company_id)?->canAddUser()) {
                    return false;
                }
                $memberships->grant($user, $this->company_id, 'external', $memberships->rolesForLevel('external', $this->company_id, []));
            }
        }

        // Add them to the project. These links name no organisation, so there is
        // no access until the project team sets one on Data health.
        \DB::table('cde_project_members')->insertOrIgnore([
            'cde_project_id' => $this->cde_project_id,
            'user_id' => $user->id,
            'role' => $user->user_type === 'client' ? $this->role : \App\Services\ProjectVisibility::PENDING,
            'invited_by' => $this->invited_by,
            'updated_at' => now(),
            'created_at' => now(),
        ]);
        \App\Services\ProjectResponsibilityMatrix::forget();

        // Mark invitation as accepted
        $this->update([
            'status' => 'accepted',
            'accepted_at' => now(),
        ]);

        return true;
    }

    /**
     * Find a valid invitation by token.
     */
    public static function findByToken(string $token): ?self
    {
        // Invitees open links while signed out or signed in to ANOTHER
        // company (consultants), so the token alone must resolve it.
        return static::withoutGlobalScope('company')->where('token', $token)
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->first();
    }

    /**
     * Get the accept URL for this invitation.
     */
    public function getAcceptUrl(): string
    {
        return url("/project-invite/{$this->token}");
    }
}
