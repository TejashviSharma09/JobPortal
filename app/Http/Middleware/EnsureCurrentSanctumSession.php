<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCurrentSanctumSession
{
    public function __construct(
        private EnsureCurrentWebSession $integrity,
        private AuthenticateSession $passwordIntegrity,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->integrity->handle($request, fn ($request) =>
            $this->passwordIntegrity->handle($request, $next));
    }
}
