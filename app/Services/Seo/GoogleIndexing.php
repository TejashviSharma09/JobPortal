<?php

namespace App\Services\Seo;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class GoogleIndexing
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const PUBLISH_URL = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

    public function publish(string $url, string $type): void
    {
        $token = $this->accessToken();
        $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post(self::PUBLISH_URL, ['url' => $url, 'type' => $type]);
        if (! $response->successful()) {
            // Do not include credentials or remote response bodies in failed-job logs.
            throw new RuntimeException('Google indexing request failed: HTTP '.$response->status());
        }
    }

    private function accessToken(): string
    {
        $path = config('seo.service_account_file');
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Google indexing service account file is missing.');
        }
        $account = json_decode(file_get_contents($path), true);
        if (! is_string($account['client_email'] ?? null) || ! is_string($account['private_key'] ?? null)) {
            throw new RuntimeException('Invalid Google indexing service account.');
        }
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/indexing',
            'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header.'.'.$claims;
        if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Google indexing JWT signing failed.');
        }
        $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->base64Url($signature),
            ]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('Google indexing token exchange failed: HTTP '.$response->status());
        }

        return $token;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
