<?php

namespace App\Services\Integrations;

use App\Exceptions\ExternalServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

final class GitHubProfileClient
{
    /**
     * Lookup only public portfolio identity, not a decision about a candidate.
     * Do not accept arbitrary URLs, request headers or credentials from callers.
     *
     * @return array{username: string, profile_url: string}
     */
    public function lookup(string $username): array
    {
        if (!$this->validUsername($username)) {
            throw new InvalidArgumentException('Provide a valid GitHub username, not a URL.');
        }

        $request = Http::baseUrl('https://api.github.com')
            ->accept('application/vnd.github+json')
            ->withHeaders(['User-Agent' => 'JobPortal-Portfolio-Lookup', 'X-GitHub-Api-Version' => '2026-03-10'])
            ->connectTimeout(2)->timeout(5)->withoutRedirecting();

        $token = config('services.github_portfolio.token');
        if (is_string($token) && $token !== '') {
            $request->withToken($token);
        }

        // GET is safe to retry once on narrowly classified transient failures.
        // Do not retry 401/403/404/429 or blanket-retry non-idempotent writes.
        try {
            $response = $request->retry(2, 200, static function (?Throwable $exception, PendingRequest $request): bool {
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && in_array($exception->response->status(), [502, 503, 504], true));
            }, throw: false)->get('/users/'.rawurlencode($username));
        } catch (ConnectionException) {
            throw new ExternalServiceException('unavailable');
        } catch (RequestException) {
            throw new ExternalServiceException('request_failed');
        }

        if (!$response->ok()) {
            throw new ExternalServiceException(match ($response->status()) {
                404 => 'not_found',
                401 => 'credentials_rejected',
                403 => $response->header('X-RateLimit-Remaining') === '0' || $response->header('Retry-After')
                    ? 'rate_limited' : 'access_denied',
                429 => 'rate_limited',
                502, 503, 504 => 'unavailable',
                default => 'request_failed',
            });
        }

        $body = $response->json();
        $login = is_array($body) ? ($body['login'] ?? null) : null;
        if (!is_string($login) || !$this->validUsername($login) || strcasecmp($login, $username) !== 0) {
            throw new ExternalServiceException('invalid_response');
        }

        // Construct the URL ourselves; never return an upstream arbitrary URL
        // or fields like email, biography, followers or account metadata.
        return ['username' => $login, 'profile_url' => 'https://github.com/'.$login];
    }

    private function validUsername(string $username): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,37}[A-Za-z0-9])?$/D', $username)
            && !str_contains($username, '--');
    }
}
