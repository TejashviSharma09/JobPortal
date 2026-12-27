<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\Auth\AccountTokens;
use App\Services\Auth\SessionSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class IntegrationController
{
    public function index(Request $request)
    {
        $user = $request->user();

        return response()->view('security.integrations', [
            'tokens' => $user->tokens()->latest('id')->limit(50)->get(['id', 'name', 'abilities', 'expires_at']),
            'linked' => $user->socialAccounts()->pluck('provider')->all(),
            'providers' => SocialController::PROVIDERS,
            'abilities' => AccountTokens::ABILITIES,
            'partners' => DB::table('oauth_clients')->whereIn('id', DB::table('oauth_access_tokens')
                ->where('user_id', $user->id)->where('revoked', false)->select('client_id'))
                ->orderBy('name')->get(['id', 'name']),
        ])->header('Cache-Control', 'no-store');
    }

    public function revokePartner(Request $request, string $client, AccountTokens $tokens, SessionSecurity $security)
    {
        DB::transaction(function () use ($request, $client, $tokens, $security) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($security->matches($request, $user), 403);
            abort_unless(DB::table('oauth_access_tokens')->where('user_id', $user->id)->where('client_id', $client)->exists()
                || DB::table('oauth_auth_codes')->where('user_id', $user->id)->where('client_id', $client)->exists(), 404);
            $tokens->revokePartner($user, $client);
        });

        return redirect()->route('security.integrations');
    }

    public function demo()
    {
        return response()->view('security.api-demo')->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'same-origin');
    }
}
