<?php

namespace App\Services\Auth;

final class SpaFrontend
{
    public static function url(string $path): string
    {
        $origin = config('spa.frontend_url');
        $parts = is_string($origin) ? parse_url($origin) : false;
        abort_unless(is_array($parts) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['query']) && !isset($parts['fragment']) && in_array($parts['path'] ?? '', ['', '/'], true)
            && (($parts['scheme'] ?? '') === 'https' || (app()->environment('local','testing') && ($parts['scheme'] ?? '') === 'http')), 503);
        return rtrim($origin, '/').'/'.ltrim($path, '/');
    }
}
