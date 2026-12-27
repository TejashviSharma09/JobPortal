<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\AccountTokens;
use App\Services\Auth\SessionSecurity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class PartnerConsent
{
    public function handle(Request $request, Closure $next): Response
    {
        return DB::transaction(function () use ($request, $next) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail() && app(SessionSecurity::class)->matches($request, $user), 403);
            if ($request->isMethod('GET')) {
                $request->session()->forget(['authToken', 'authRequest', 'partner.consent']);
                $data = $request->validate([
                    'client_id' => ['required', 'uuid'],
                    'response_type' => ['required', 'in:code'],
                    'redirect_uri' => ['required', 'string', 'max:2048'],
                    'state' => ['required', 'string', 'max:255'],
                    'scope' => ['required', 'in:'.AccountTokens::PARTNER_JOBS],
                    'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/D'],
                    'code_challenge_method' => ['required', 'in:S256'],
                ]);
                // Force explicit consent on every authorization; Passport
                // still validates the registered client and redirect URI.
                $request->query->set('prompt', 'consent');
                $request->session()->put('partner.consent', [
                    'user_id' => (int) $user->id,
                    'version' => (int) $user->auth_version,
                    'expires_at' => now()->addMinutes(5)->timestamp,
                ]);
            } else {
                $consent = $request->session()->pull('partner.consent');
                abort_unless(is_array($consent) && $consent['user_id'] === (int) $user->id
                    && $consent['version'] === (int) $user->auth_version
                    && $consent['expires_at'] > now()->timestamp, 403);
            }

            return $next($request);
        });
    }
}
