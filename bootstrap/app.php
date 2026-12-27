<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [\App\Http\Middleware\SetLocale::class]);
        // Restrict password-reset and verification link hosts to the canonical APP_URL.
        $middleware->trustHosts(at: fn () => [
            '^'.preg_quote((string) parse_url(config('app.url'), PHP_URL_HOST), '/').'$',
        ], subdomains: false);

        // $middleware->alias([
        //     "employer-check" => App\Http\Middleware\EmployerCheck::class, 
        // ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token']);
    })->create();
