<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Bridge\AuthCodeRepository;

final class LockedAuthCodeRepository extends AuthCodeRepository
{
    public function isAuthCodeRevoked(string $codeId): bool
    {
        $id = DB::table('oauth_auth_codes')->where('id', $codeId)->value('user_id');
        // The token endpoint must hold the transaction through redemption.
        if (!$id || DB::transactionLevel() < 1 || !User::query()->lockForUpdate()->find($id)?->hasVerifiedEmail()) {
            return true;
        }

        return !DB::table('oauth_auth_codes')->where('id', $codeId)->where('revoked', false)
            ->where('expires_at', '>', now())->lockForUpdate()->first();
    }
}
