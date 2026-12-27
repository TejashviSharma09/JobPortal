<?php

namespace Tests\Feature\Security;

use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ApiHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function sessionAs(User $user): static
    {
        Auth::shouldUse('web');
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost');
    }

    public function test_bookmark_idempotency_binds_key_to_account_and_payload(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $job = Job::factory()->create();
        $second = Job::factory()->create();
        $url = '/api/v1/me/saved-jobs';
        $this->sessionAs($a)->postJson($url, ['job_id' => $job->id])->assertUnprocessable();
        $key = 'test-unique-key-12345';
        $this->sessionAs($a)->withHeader('Idempotency-Key', $key)
            ->postJson($url, ['job_id' => $job->id, 'user_id' => $b->id])
            ->assertOk()->assertHeader('Idempotency-Replayed', 'false')->assertJsonPath('data.job_id', $job->id);
        $this->sessionAs($a)->postJson($url, ['job_id' => $job->id])
            ->assertOk()->assertHeader('Idempotency-Replayed', 'true');
        $this->sessionAs($a)->postJson($url, ['job_id' => $second->id])->assertConflict();
        $this->assertDatabaseHas('saved_jobs', ['user_id' => $a->id, 'job_id' => $job->id]);
        $this->assertDatabaseMissing('saved_jobs', ['user_id' => $b->id, 'job_id' => $job->id]);
        $this->sessionAs($b)->postJson($url, ['job_id' => $second->id])->assertOk()->assertHeader('Idempotency-Replayed', 'false');
        $this->assertDatabaseCount('saved_jobs', 2);
        $this->assertDatabaseCount('api_idempotency_keys', 2);
        $this->assertDatabaseMissing('api_idempotency_keys', ['key_hash' => $key]);
        $job->delete();
        $this->sessionAs($a)->postJson($url, ['job_id' => $job->id])->assertNotFound();
    }

    public function test_mutation_denies_guest_bearer_unverified_and_stale_accounts(): void
    {
        $job = Job::factory()->create();
        $url = '/api/v1/me/saved-jobs';
        $this->withHeader('Idempotency-Key', 'test-unique-key-12345')->postJson($url, ['job_id' => $job->id])->assertUnauthorized();
        $user = User::factory()->create();
        $token = $user->createToken('reader', ['saved-jobs:read'], now()->addDay());
        Auth::forgetGuards();
        $this->withToken($token->plainTextToken)->postJson($url, ['job_id' => $job->id])->assertForbidden();
        $this->flushHeaders()->withHeader('Idempotency-Key', 'test-unique-key-12345');
        $this->sessionAs(User::factory()->unverified()->create())->postJson($url, ['job_id' => $job->id])->assertForbidden();
        $user->forceFill(['auth_version' => 1])->save();
        $this->sessionAs($user)->postJson($url, ['job_id' => $job->id])->assertUnauthorized();
        $this->assertDatabaseCount('saved_jobs', 0);
    }

    public function test_mutation_requires_real_csrf_even_with_valid_session_and_key(): void
    {
        config(['sanctum.middleware.validate_csrf_token' => StrictMutationCsrf::class]);
        $user = User::factory()->create();
        $job = Job::factory()->create();
        $this->sessionAs($user)->withSession(['_token' => 'test-csrf'])
            ->withHeader('Idempotency-Key', 'csrf-unique-key-12345')
            ->postJson('/api/v1/me/saved-jobs', ['job_id' => $job->id])
            ->assertStatus(419)->assertJsonPath('error.code', 'csrf_token_mismatch');
        $this->assertDatabaseCount('saved_jobs', 0);
        $this->sessionAs($user)->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->postJson('/api/v1/me/saved-jobs', ['job_id' => $job->id])->assertOk();
    }

    public function test_api_mutation_rate_limit_and_key_expiry(): void
    {
        $user = User::factory()->create();
        $job = Job::factory()->create();
        $url = '/api/v1/me/saved-jobs';
        for ($i = 0; $i < 20; $i++) {
            $this->sessionAs($user)->withHeader('Idempotency-Key', 'rate-limit-key-12345')
                ->postJson($url, ['job_id' => $job->id])->assertOk();
        }
        $this->sessionAs($user)->postJson($url, ['job_id' => $job->id])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(25)->hours();
        $this->sessionAs($user)->postJson($url, ['job_id' => $job->id])->assertOk()->assertHeader('Idempotency-Replayed', 'false');
        $this->assertDatabaseCount('saved_jobs', 1);
        $this->assertDatabaseCount('api_idempotency_keys', 1);
    }
}


class StrictMutationCsrf extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
