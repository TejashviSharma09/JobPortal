<?php

namespace App\Http\Middleware;

use App\Services\Localization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = $user?->locale;
        if (!Localization::validLocale($locale)) {
            $locale = $request->session()->get('locale');
        }
        $previousLocale = app()->getLocale();
        app()->setLocale(Localization::validLocale($locale) ? $locale : Localization::defaultLocale());

        $timezone = $user?->timezone;
        if (!Localization::validTimezone($timezone)) {
            $timezone = $request->session()->get('display_timezone');
        }
        $request->attributes->set('display_timezone', Localization::validTimezone($timezone) ? $timezone : 'UTC');

        try {
            return $next($request);
        } finally {
            // Long-lived workers and subsequent requests must not retain this user locale.
            app()->setLocale($previousLocale);
        }
    }
}
