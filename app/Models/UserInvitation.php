<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserInvitation extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $fillable = [
        'user_id',
        'company_id',
        'invited_by',
        'email',
        'token',
        'status',
        'expires_at',
        'accepted_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];

    // ─── Relationships ───────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    // ─── Scopes ──────────────────────────────────────────────

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->where('status', 'pending')
            ->where('expires_at', '>', now());
    }

    // ─── Helpers ─────────────────────────────────────────────

    /**
     * Create a new invitation for a user.
     */
    public static function createForUser(User $user, ?int $invitedBy = null, int $expiryDays = 30): self
    {
        // Revoke any existing pending invitations for this user
        static::withoutGlobalScope('company')->where('user_id', $user->id)
            ->where('status', 'pending')
            ->update(['status' => 'revoked']);

        return static::create([
            'user_id' => $user->id,
            'company_id' => $user->company_id,
            'invited_by' => $invitedBy ?? auth()->id(),
            'email' => $user->email,
            'token' => Str::random(64),
            'status' => 'pending',
            'expires_at' => now()->addDays($expiryDays),
        ]);
    }

    /**
     * Find a valid invitation by token.
     */
    public static function findByToken(string $token): ?self
    {
        // Invitees open links while signed out or signed in to ANOTHER
        // company (consultants), so the token alone must resolve it.
        return static::withoutGlobalScope('company')->where('token', $token)
            ->valid()
            ->first()?->forCurrentAddress();
    }

    /** A link opens the account only while the address it was sent to is still the account's. */
    protected function forCurrentAddress(): ?self
    {
        return $this->user && strcasecmp((string) $this->email, (string) $this->user->email) === 0 ? $this : null;
    }

    /** Is it still worth something: the person is active in the company and has not joined yet? */
    public function stillWanted(): bool
    {
        return $this->status !== 'accepted' && $this->forCurrentAddress() && $this->user?->is_active && ! $this->user->hasJoined()
            && DB::table('company_user')->where('company_id', $this->company_id)->where('user_id', $this->user_id)->where('is_active', true)->exists();
    }

    /** They got in, by whatever way: nothing is pending any more. */
    public static function settle(User $user): void
    {
        static::withoutGlobalScope('company')->where('user_id', $user->id)->where('status', 'pending')
            ->update(['status' => 'accepted', 'accepted_at' => now()]);
    }

    /**
     * Check if the invitation is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Check if the invitation is still valid.
     */
    public function isValid(): bool
    {
        return $this->status === 'pending' && ! $this->isExpired();
    }

    /**
     * Accept the invitation.
     */
    public function accept(): bool
    {
        if (! $this->isValid()) {
            return false;
        }

        $this->update([
            'status' => 'accepted',
            'accepted_at' => now(),
        ]);

        // Mark user's email as verified
        $this->user->update([
            'email_verified_at' => now(),
        ]);

        return true;
    }

    /**
     * Get the accept URL for this invitation.
     */
    public function getAcceptUrl(): string
    {
        return url("/invitation/accept/{$this->token}");
    }
}
