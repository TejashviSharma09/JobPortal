<?php

namespace App\Http\Middleware;

use App\Services\Auth\SessionSecurity;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentWebSession
{
    public function __construct(private SessionSecurity $security) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Do not collect credentials, setup keys or recovery-code responses
        // even when a developer has enabled the optional Debugbar package.
        if ($request->is('auth', 'auth/*', 'login', 'logout', 'register', 'forgot-password',
            'reset-password', 'reset-password/*', 'confirm-password', 'two-factor-challenge',
            'security', 'security/*', 'profile', 'profile/*', 'social/*', 'oauth/*', 'api/v1/me*', 'api/v1/session/*')
            && app()->bound('debugbar') && config('debugbar.enabled') !== false) {
            app('debugbar')->disable();
        }

        $guard = SessionSecurity::guard();
        $user = $guard->user();

        if ($user) {
            // An ordinary, valid Laravel remember token can establish a new
            // non-MFA session. MFA users must always complete the challenge.
            if ($guard->viaRemember() && !$user->twoFactorEnabled()) {
                $this->security->mark($request, $user);
                $request->session()->forget('auth.password_confirmed_at');
            } elseif ($guard->viaRemember() || !$this->security->matches($request, $user)) {
                $guard->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                throw new AuthenticationException('Unauthenticated.', ['web']);
            }
        }

        return $next($request);
    }
}
