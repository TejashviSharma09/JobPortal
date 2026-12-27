<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final class EnsureSanctumAccount
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if (!$user instanceof User || !($token instanceof PersonalAccessToken || $token instanceof TransientToken) ||
            ($token instanceof PersonalAccessToken && (int) $token->auth_version !== (int) $user->auth_version) ||
            ($token instanceof TransientToken && (!$request->attributes->get('sanctum') || !$request->hasSession()
                || !app(SessionSecurity::class)->matches($request, $user)))) {
            throw new UnauthorizedHttpException('Bearer');
        }

        abort_unless($user->hasVerifiedEmail(), 403);
        abort_unless($user->tokenCan($ability), 403);

        return $next($request);
    }
}
