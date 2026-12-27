<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccountTokens
{
    public const ABILITIES = ['profile:read', 'saved-jobs:read'];
    public const PARTNER_JOBS = 'partner:jobs:read';
    public const PARTNER_STATUS = 'partner:status';

    // Caller holds the user's lock, shared with token issuance/refresh.
    public function revokeAll(User $user): void
    {
        $user->tokens()->delete();
        $this->revokePartner($user);
    }

    public function revokePartner(User $user, ?string $clientId = null): void
    {
        $tokens = DB::table('oauth_access_tokens')->where('user_id', $user->id)
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId));
        DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $tokens)->select('id'))
            ->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);
        DB::table('oauth_auth_codes')->where('user_id', $user->id)
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
            ->update(['revoked' => true]);
    }
}
