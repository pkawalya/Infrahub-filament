<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** An existing account's invitation to join a company; accepted by the person. */
class CompanyInvitation extends Model
{
    use Concerns\BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'level', 'projects', 'token', 'invited_by', 'status', 'expires_at', 'accepted_at'];

    protected $casts = ['projects' => 'array', 'expires_at' => 'datetime', 'accepted_at' => 'datetime'];

    public static function newToken(): string
    {
        return Str::random(48);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    public function acceptUrl(): string
    {
        return route('company-invitation.show', $this->token);
    }
}
