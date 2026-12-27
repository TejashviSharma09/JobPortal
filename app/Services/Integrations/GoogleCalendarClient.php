<?php

namespace App\Services\Integrations;

use App\Enums\InterviewStatus;
use App\Exceptions\CalendarIntegrationException;
use App\Models\GoogleCalendarConnection;
use App\Models\Interview;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class GoogleCalendarClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/calendar.events.owned';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    public static function settings(): array
    {
        return config('recruitment_integrations.calendar');
    }

    public static function enabled(): bool
    {
        $config = self::settings();
        return $config['enabled'] && filled($config['client_id']) && filled($config['client_secret'])
            && filled($config['redirect_uri']);
    }

    public function authorizationUrl(string $state, string $verifier): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => self::settings()['client_id'], 'redirect_uri' => self::settings()['redirect_uri'],
            'response_type' => 'code', 'scope' => 'openid '.self::SCOPE, 'access_type' => 'offline',
            'prompt' => 'consent', 'state' => $state, 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(string $code, string $verifier): array
    {
        $tokens = $this->tokens(['grant_type' => 'authorization_code', 'code' => $code,
            'redirect_uri' => self::settings()['redirect_uri'], 'code_verifier' => $verifier], true);
        try {
            $response = $this->http()->withToken($tokens['access_token'])->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            throw new CalendarIntegrationException('unavailable');
        }
        $subject = $response->json('sub');
        if (!$response->ok() || !is_string($subject) || $subject === '' || strlen($subject) > 512) {
            throw new CalendarIntegrationException('identity_unavailable');
        }
        // Subject binds reconnects to the same calendar account, not local sign-in.
        return $tokens + ['subject_hash' => hash('sha256', $subject)];
    }

    public function accessToken(GoogleCalendarConnection $connection): string
    {
        if ($connection->access_token && $connection->expires_at?->gt(now()->addMinute())) {
            return $connection->access_token;
        }
        if (!$connection->refresh_token) throw new CalendarIntegrationException('reconnect_required');
        $tokens = $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token], false);
        $connection->forceFill($tokens)->saveOrFail();
        return $connection->access_token;
    }

    private function tokens(array $fields, bool $initial): array
    {
        $settings = self::settings();
        try {
            // OAuth code/refresh exchange is deliberately not blindly retried.
            $response = $this->http()->asForm()->post(self::TOKEN_URL, $fields + [
                'client_id' => $settings['client_id'], 'client_secret' => $settings['client_secret'],
            ]);
        } catch (ConnectionException) {
            throw new CalendarIntegrationException('unavailable');
        }
        if (!$response->ok()) {
            throw new CalendarIntegrationException(in_array($response->status(), [400, 401, 403], true) ? 'reconnect_required' : 'unavailable');
        }
        $data = $response->json();
        if (!is_array($data) || !is_string($data['access_token'] ?? null) || $data['access_token'] === ''
            || !is_int($data['expires_in'] ?? null) || $data['expires_in'] < 60 || $data['expires_in'] > 86400
            || !is_string($data['token_type'] ?? null) || strtolower($data['token_type']) !== 'bearer'
            || (($initial || isset($data['scope'])) && (!is_string($data['scope'] ?? null)
                || !in_array(self::SCOPE, explode(' ', $data['scope']), true)))
            || ($initial && (!is_string($data['refresh_token'] ?? null) || $data['refresh_token'] === ''))) {
            throw new CalendarIntegrationException('invalid_grant_response');
        }
        $result = ['access_token' => $data['access_token'], 'expires_at' => now()->addSeconds($data['expires_in'])];
        if (is_string($data['refresh_token'] ?? null) && $data['refresh_token'] !== '') {
            $result['refresh_token'] = $data['refresh_token'];
        }
        return $result;
    }

    // Sync one organizer's private calendar event; no candidate names, emails,
    // feedback, meeting links or invitations are transmitted.
    public function synchronize(Interview $interview, string $eventId, GoogleCalendarConnection $connection): void
    {
        try {
            $token = $this->accessToken($connection);
            $http = $this->http()->withToken($token);
            $url = self::EVENTS_URL.'/'.rawurlencode($eventId);
            $existing = $http->get($url);
            if ($existing->status() === 401) {
                // Invalidate only the cached access token, then refresh once.
                $connection->forceFill(['expires_at' => now()])->saveOrFail();
                $http = $this->http()->withToken($this->accessToken($connection));
                $existing = $http->get($url);
            }
            $missing = in_array($existing->status(), [404, 410], true);
            if (!$missing && !$existing->ok()) throw new CalendarIntegrationException('calendar_read_failed');
            if (!$missing && $existing->json('extendedProperties.private.jobportal_sync') !== $eventId) {
                throw new CalendarIntegrationException('event_identity_mismatch');
            }

            if ($interview->status === InterviewStatus::Cancelled) {
                if (!$missing) {
                    $result = $http->delete($url.'?sendUpdates=none');
                    if (!$result->successful() && !in_array($result->status(), [404, 410], true)) {
                        throw new CalendarIntegrationException('calendar_delete_failed');
                    }
                }
                return;
            }
            // Keep completed events as historical calendar records; never create
            // a new appointment for an already finished interview.
            if ($interview->status !== InterviewStatus::Scheduled) return;
            $payload = [
                'summary' => 'JobPortal interview', 'visibility' => 'private',
                'start' => ['dateTime' => $interview->starts_at->utc()->toRfc3339String()],
                'end' => ['dateTime' => $interview->ends_at->utc()->toRfc3339String()],
                'extendedProperties' => ['private' => ['jobportal_sync' => $eventId]],
            ];
            $result = $missing
                ? $http->post(self::EVENTS_URL.'?sendUpdates=none', $payload + ['id' => $eventId])
                : $http->patch($url.'?sendUpdates=none', $payload);
            // If insert succeeded but response was lost, next attempt GETs the
            // deterministic persisted ID rather than creating a second event.
            if (!$result->successful() || $result->json('id') !== $eventId) {
                throw new CalendarIntegrationException('calendar_write_failed');
            }
        } catch (ConnectionException) {
            throw new CalendarIntegrationException('unavailable');
        }
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(2)->timeout(6)->withoutRedirecting();
    }
}
