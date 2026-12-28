<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProtectAuthTransport
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is('sanctum/*', 'spa-auth/*', 'api/v1/spa/*', 'oauth/*', 'social/*', 'security/*',
            'payments/*', 'jobs/*/promotion', 'companies/*/payments', 'companies/*/google-reviews', 'platform-admin/payments*', 'api/v1/me*', 'api/v1/session/*', 'api/v1/partner/*', 'api/v1/webhooks/*')) {
            return $next($request);
        }

        if (app()->bound('debugbar') && config('debugbar.enabled') !== false) {
            app('debugbar')->disable();
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', $request->routeIs('security.api-demo') ? 'same-origin' : 'no-referrer');

        return $response;
    }
}
