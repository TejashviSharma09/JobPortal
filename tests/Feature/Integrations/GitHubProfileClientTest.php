<?php

namespace Tests\Feature\Integrations;

use App\Exceptions\ExternalServiceException;
use App\Services\Integrations\GitHubProfileClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GitHubProfileClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.github_portfolio.token' => null]);
    }

    public function test_public_get_uses_fixed_host_configured_credentials_and_explicit_response_fields(): void
    {
        config(['services.github_portfolio.token' => 'test-service-token']);
        Http::fake(['https://api.github.com/users/example' => Http::response([
            'login' => 'Example', 'email' => 'do-not-return@example.test', 'html_url' => 'https://untrusted.test',
        ])]);

        $this->assertSame(['username' => 'Example', 'profile_url' => 'https://github.com/Example'],
            app(GitHubProfileClient::class)->lookup('example'));
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://api.github.com/users/example'
            && $request->hasHeader('Authorization', 'Bearer test-service-token')
            && $request->hasHeader('X-GitHub-Api-Version', '2026-03-10'));
        Http::assertSentCount(1);
    }

    public function test_only_transient_read_errors_are_retried_once(): void
    {
        Http::fake(['https://api.github.com/users/example' => Http::sequence()
            ->push(['message' => 'temporary upstream failure'], 503)->push(['login' => 'example'], 200)]);
        $this->assertSame('example', app(GitHubProfileClient::class)->lookup('example')['username']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => !$request->hasHeader('Authorization'));
    }

    public function test_connection_failure_is_bounded_and_redacted(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            ++$attempts;

            return Http::failedConnection('sensitive upstream diagnostic');
        });
        try {
            app(GitHubProfileClient::class)->lookup('example');
            $this->fail('Expected connection failure.');
        } catch (ExternalServiceException $exception) {
            $this->assertSame('unavailable', $exception->reason);
            $this->assertStringNotContainsString('sensitive', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertSame(2, $attempts);
    }

    public static function nonRetryableStatuses(): array
    {
        return [[401, 'credentials_rejected'], [403, 'access_denied'], [404, 'not_found'],
            [429, 'rate_limited'], [302, 'request_failed'], [500, 'request_failed']];
    }

    #[DataProvider('nonRetryableStatuses')]
    public function test_non_retryable_failures_do_not_leak_provider_data(int $status, string $reason): void
    {
        Http::fake(['https://api.github.com/users/example' => Http::response(['message' => 'private diagnostic'], $status)]);
        try {
            app(GitHubProfileClient::class)->lookup('example');
            $this->fail('Expected external service failure.');
        } catch (ExternalServiceException $exception) {
            $this->assertSame($reason, $exception->reason);
            $this->assertStringNotContainsString('private diagnostic', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_rate_limit_headers_do_not_trigger_retries(): void
    {
        Http::fake(['https://api.github.com/users/example' => Http::response([], 403, ['X-RateLimit-Remaining' => '0'])]);
        $this->artisan('integrations:github-profile', ['username' => 'example'])
            ->expectsOutput('GitHub profile lookup failed: rate_limited')->assertFailed();
        Http::assertSentCount(1);
    }

    public function test_persistent_transient_failure_stops_after_two_attempts(): void
    {
        Http::fake(['https://api.github.com/users/example' => Http::sequence()->push([], 502)->push([], 504)]);
        $this->artisan('integrations:github-profile', ['username' => 'example'])
            ->expectsOutput('GitHub profile lookup failed: unavailable')->assertFailed();
        Http::assertSentCount(2);
    }

    public function test_invalid_payload_and_invalid_input_fail_closed(): void
    {
        Http::fake(['https://api.github.com/users/example' => Http::response(['login' => 'different'], 200)]);
        $this->artisan('integrations:github-profile', ['username' => 'example'])
            ->expectsOutput('GitHub profile lookup failed: invalid_response')->assertFailed();
        Http::assertSentCount(1);
        try {
            app(GitHubProfileClient::class)->lookup('https://127.0.0.1/secret');
            $this->fail('Expected invalid input rejection.');
        } catch (InvalidArgumentException) {
            Http::assertSentCount(1);
        }
    }
}
