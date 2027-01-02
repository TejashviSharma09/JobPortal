<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class AIEngineClient
{
    public function call(string $path, string $tenant, string $actor, string $scope, array $payload, string $key, int $timeout = 45): array
    {
        $secret = (string) config('ai_engine.secret');
        if (!config('ai_engine.enabled') || strlen($secret) < 32) {
            throw new RuntimeException('AI service is not configured');
        }
        $b64 = static fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $body = $b64(json_encode([
            'iss'=>'jobportal','aud'=>'aiengine','sub'=>$actor,'tenant'=>$tenant,
            'scope'=>[$scope], 'iat'=>time(), 'exp'=>time()+90,
        ], JSON_THROW_ON_ERROR));
        $sig = $b64(hash_hmac('sha256', $head.'.'.$body, $secret, true));
        $response = Http::baseUrl(rtrim((string) config('ai_engine.url'), '/'))
            ->withToken($head.'.'.$body.'.'.$sig)->acceptJson()
            ->withHeaders(['Idempotency-Key'=>$key])->connectTimeout(3)->timeout($timeout)
            ->withOptions(['allow_redirects'=>false])->post($path, $payload);
        if (!$response->successful() || !is_array($response->json())) {
            throw new RuntimeException('AI request failed: '.$response->status());
        }
        return $response->json();
    }
}
