<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSpaSession
{
    public function handle(Request $request, Closure $next): Response
    {
        // EnsureSanctumAccount must also run: it verifies session version,
        // MFA, email verification and stateful request context.
        abort_unless($request->user()?->currentAccessToken() instanceof TransientToken, 403);

        return $next($request);
    }
}
