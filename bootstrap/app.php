<?php

use App\Exceptions\ApiExceptionResponse;
use App\Http\Middleware\EnsureCurrentWebSession;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureCurrentWebSession::class,
            \App\Http\Middleware\SetLocale::class,
        ]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureCurrentWebSession::class);
        // Restrict password-reset and verification link hosts to the canonical APP_URL.
        $middleware->trustHosts(at: fn () => [
            '^'.preg_quote((string) parse_url(config('app.url'), PHP_URL_HOST), '/').'$',
        ], subdomains: false);

        // $middleware->alias([
        //     "employer-check" => App\Http\Middleware\EmployerCheck::class, 
        // ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'code', 'recovery_code']);
        $exceptions->render(fn (Throwable $exception, Request $request) =>
            ApiExceptionResponse::render($exception, $request));
    })->create();
