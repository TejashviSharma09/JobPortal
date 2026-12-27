<?php

namespace App\Models;

use App\Enums\MembershipRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyInvitation extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['email_key', 'pending_key', 'mail_claim_token', 'mail_claimed_until'];

    protected function casts(): array
    {
        return [
            'role' => MembershipRole::class,
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'mail_sent_at' => 'immutable_datetime',
            'mail_claimed_until' => 'immutable_datetime',
        ];
    }

    // Use exact verified address matching, independent of database collation.
    // Never normalize plus aliases or case into a different account's identity.
    public static function emailKey(string $email): string
    {
        return hash('sha256', $email);
    }

    public function isPending(): bool
    {
        return $this->pending_key !== null && $this->accepted_at === null
            && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNotNull('pending_key')->whereNull('accepted_at')
            ->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->accepted_at !== null => __('Accepted'),
            $this->revoked_at !== null => __('Revoked'),
            !$this->isPending() => __('Expired'),
            default => __('Pending'),
        };
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
