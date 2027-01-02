<?php

namespace Tests\Feature;

use App\Services\Seo\GoogleIndexing;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GoogleIndexingSeoTest extends TestCase
{
    public function test_service_account_exchange_and_notification_use_fixed_google_endpoints(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $privateKey));
        $path = tempnam(sys_get_temp_dir(), 'seo-test-');
        $this->assertNotFalse($path);
        try {
            file_put_contents($path, json_encode([
                'client_email' => 'test@example.test', 'private_key' => $privateKey,
                'token_uri' => 'https://untrusted.example.test/token',
            ], JSON_THROW_ON_ERROR));
            config(['seo.service_account_file' => $path]);
            Http::preventStrayRequests();
            Http::fake([
                'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token']),
                'https://indexing.googleapis.com/v3/urlNotifications:publish' => Http::response([]),
            ]);

            app(GoogleIndexing::class)->publish('https://jobs.example.test/jobs/1', 'URL_DELETED');

            Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
                && $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && count(explode('.', $request['assertion'])) === 3);
            Http::assertSent(fn (Request $request) => $request->url() === 'https://indexing.googleapis.com/v3/urlNotifications:publish'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request['url'] === 'https://jobs.example.test/jobs/1'
                && $request['type'] === 'URL_DELETED');
            Http::assertSentCount(2);
        } finally {
            unlink($path);
        }
    }
}
