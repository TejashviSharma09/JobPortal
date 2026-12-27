<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePartnerOAuthEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('partner_oauth.enabled'), 404);
        if (app()->bound('debugbar') && config('debugbar.enabled') !== false) {
            app('debugbar')->disable();
        }

        return $next($request);
    }
}
