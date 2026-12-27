<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Bridge\RefreshTokenRepository;

final class LockedRefreshTokenRepository extends RefreshTokenRepository
{
    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        $id = DB::table('oauth_refresh_tokens as refresh')
            ->join('oauth_access_tokens as access', 'access.id', '=', 'refresh.access_token_id')
            ->where('refresh.id', $tokenId)->value('access.user_id');

        if (!$id || DB::transactionLevel() < 1 || !User::query()->lockForUpdate()->find($id)?->hasVerifiedEmail()) {
            return true;
        }

        $token = DB::table('oauth_refresh_tokens')->where('id', $tokenId)->where('revoked', false)
            ->where('expires_at', '>', now())->lockForUpdate()->first();

        return !$token || !DB::table('oauth_access_tokens')->where('id', $token->access_token_id)
            ->where('user_id', $id)->where('revoked', false)->lockForUpdate()->first();
    }
}
