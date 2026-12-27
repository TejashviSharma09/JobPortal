<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

class ExternalAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_personal_tokens_require_abilities_and_expiration(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Read', ['profile:read'], now()->addDay());
        $this->withToken($token->plainTextToken)->getJson('/api/v1/me')
            ->assertOk()->assertJsonPath('data.id', $user->id)->assertJsonMissingPath('data.password');
        Auth::forgetGuards();
        $this->getJson('/api/v1/me/saved-jobs')->assertForbidden();
        Auth::forgetGuards();
        $this->postJson('/api/v1/session/check')->assertForbidden();
        $token->accessToken->forceFill(['expires_at' => now()->subMinute()])->save();
        Auth::forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_saved_jobs_are_filtered_to_current_account_and_public_jobs(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $own = Job::factory()->create();
        $draft = Job::factory()->draft()->create();
        $foreign = Job::factory()->create();
        DB::table('saved_jobs')->insert([
            ['user_id' => $user->id, 'job_id' => $own->id],
            ['user_id' => $user->id, 'job_id' => $draft->id],
            ['user_id' => $other->id, 'job_id' => $foreign->id],
        ]);
        $token = $user->createToken('Saved', ['saved-jobs:read'], now()->addDay());
        $this->withToken($token->plainTextToken)->getJson('/api/v1/me/saved-jobs')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        Auth::forgetGuards();
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_token_management_is_password_confirmed_and_account_revocation_deletes_tokens(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('security.tokens.store'), ['name' => 'CLI', 'abilities' => ['profile:read'], 'days' => 1])
            ->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->postJson(route('security.tokens.store'), ['name' => 'CLI', 'abilities' => ['*'], 'days' => 1])->assertUnprocessable();
        $response = $this->post(route('security.tokens.store'), ['name' => 'CLI', 'abilities' => ['profile:read'], 'days' => 1])
            ->assertOk()->assertViewIs('security.personal-token');
        $plain = $response->viewData('token');
        $this->assertDatabaseHas('personal_access_tokens', ['token' => hash('sha256', explode('|', $plain, 2)[1])]);
        $this->delete(route('security.sessions.revoke'))->assertRedirect();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_stateful_session_uses_existing_web_identity_and_rejects_stale_version(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost')
            ->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
        Auth::shouldUse('web');
        Auth::forgetGuards();
        $this->actingAs($user, 'web')->postJson('/api/v1/session/check')->assertOk();
        $user->forceFill(['auth_version' => 1])->save();
        Auth::shouldUse('web');
        Auth::forgetGuards();
        $this->actingAs($user, 'web')->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_social_identity_must_be_linked_and_state_is_single_use(): void
    {
        config(['services.google.client_id' => 'test', 'services.google.client_secret' => 'test',
            'services.google.redirect' => 'http://localhost/social/google/callback']);
        $user = User::factory()->create();
        $identity = (new SocialUser)->map(['id' => 'provider-subject', 'email' => $user->email]);
        $this->post(route('social.login', 'google'))->assertRedirect();
        $state = session('state');
        $this->get(route('social.callback', ['provider' => 'google', 'code' => 'code', 'state' => 'bad']))
            ->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->get(route('social.callback', ['provider' => 'google', 'code' => 'code', 'state' => $state]))
            ->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->post(route('social.login', 'google'))->assertRedirect();
        $state = session('state');
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn(new class($identity) {
            public function __construct(private SocialUser $identity) {}
            public function user() { return $this->identity; }
        });
        $this->get(route('social.callback', ['provider' => 'google', 'code' => 'code', 'state' => $state]))
            ->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_social_link_requires_local_password_and_mfa_is_not_bypassed(): void
    {
        config(['services.github.client_id' => 'test', 'services.github.client_secret' => 'test',
            'services.github.redirect' => 'http://localhost/social/github/callback']);
        $user = User::factory()->create();
        $identity = (new SocialUser)->map(['id' => 123, 'email' => 'different@example.com']);
        $this->actingAs($user)->post(route('security.social.link', 'github'))->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()])->post(route('security.social.link', 'github'))->assertRedirect();
        $state = session('state');
        Socialite::shouldReceive('driver')->with('github')->once()->andReturn(new class($identity) {
            public function __construct(private SocialUser $identity) {}
            public function user() { return $this->identity; }
        });
        $this->get(route('social.callback', ['provider' => 'github', 'code' => 'code', 'state' => $state]))
            ->assertRedirect(route('security.integrations'));
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'github',
            'provider_user_id' => hash('sha256', '123')]);
        $this->assertSame(1, $user->fresh()->auth_version);
        $this->delete(route('logout'))->assertRedirect();
        $user->refresh()->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->withSession(['state' => 'known-state', 'social.intent' => [
            'provider' => 'github', 'purpose' => 'login', 'expires_at' => now()->addMinute()->timestamp,
        ]]);
        Socialite::shouldReceive('driver')->with('github')->once()->andReturn(new class($identity) {
            public function __construct(private SocialUser $identity) {}
            public function user() { return $this->identity; }
        });
        $this->get(route('social.callback', ['provider' => 'github', 'code' => 'code', 'state' => 'known-state']))
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->assertSame($user->id, session(SessionSecurity::PENDING)['user_id']);
    }

    public function test_stateful_csrf_and_cors_allowlist_are_enforced(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:3000'], 'sanctum.stateful' => ['localhost:3000'],
            'sanctum.middleware.validate_csrf_token' => StrictCsrfForTest::class]);
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost:3000')
            ->withSession(['_token' => 'csrf-test-token'])->postJson('/api/v1/session/check')->assertStatus(419);
        Auth::shouldUse('web');
        Auth::forgetGuards();
        $this->actingAs($user, 'web')->withHeader('X-CSRF-TOKEN', 'csrf-test-token')
            ->postJson('/api/v1/session/check')->assertOk()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        $this->withHeader('Origin', 'https://untrusted.example')->getJson('/api/v1/me')
            ->assertUnauthorized()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    }

    public function test_partner_api_is_disabled_without_keys_or_configuration(): void
    {
        $this->getJson('/api/v1/partner/status')->assertNotFound();
        $this->postJson('/oauth/token', [])->assertNotFound();
    }

    public function test_token_ids_do_not_grant_cross_account_revocation_and_stale_abilities_fail(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $other->createToken('Other', ['profile:read'], now()->addDay());
        $this->actingAs($user, 'web')->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('security.tokens.destroy', $token->accessToken->id))->assertNotFound();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->delete(route('logout'));
        $other->forceFill(['auth_version' => 3])->save();
        Auth::forgetGuards();
        $this->withToken($token->plainTextToken)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_oauth_rejects_wrong_grants_scopes_and_missing_pkce(): void
    {
        $this->enablePartner();
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Machine');
        $this->postJson('/oauth/token', ['grant_type' => 'password'])->assertStatus(400)
            ->assertJsonPath('error', 'unsupported_grant_type');
        $this->postJson('/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->id,
            'client_secret' => $client->plainSecret, 'scope' => 'partner:jobs:read'])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_scope');
        $this->postJson('/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $client->id])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        $public = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Partner', ['https://partner.example/callback'], false);
        $this->actingAs(User::factory()->create(), 'web')->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/oauth/authorize?'.http_build_query([
                'client_id' => $public->id, 'redirect_uri' => 'https://partner.example/callback', 'response_type' => 'code',
                'scope' => 'partner:jobs:read', 'state' => 'state',
            ]))->assertUnprocessable();
        $this->assertDatabaseCount('oauth_auth_codes', 0);
    }

    private function enablePartner(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        config(['partner_oauth.enabled' => true, 'passport.private_key' => $private,
            'passport.public_key' => openssl_pkey_get_details($key)['key']]);
    }

    public function test_client_credentials_jwt_is_verified_and_cannot_read_company_jobs(): void
    {
        $this->enablePartner();
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Machine');
        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'client_credentials', 'client_id' => $client->id,
            'client_secret' => $client->plainSecret, 'scope' => 'partner:status',
        ])->assertOk()->json('access_token');
        $this->withToken($token)->getJson('/api/v1/partner/status')->assertOk();
        $this->getJson('/api/v1/partner/companies/1/jobs')->assertForbidden();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($token.'tampered')->getJson('/api/v1/partner/status')->assertUnauthorized();
        DB::table('oauth_access_tokens')->where('client_id', $client->id)->update(['revoked' => true]);
        $this->withToken($token)->getJson('/api/v1/partner/status')->assertUnauthorized();
    }

    public function test_pkce_consent_refresh_rotation_and_tenant_authorization(): void
    {
        $this->enablePartner();
        $user = User::factory()->create();
        $own = Company::factory()->create();
        $other = Company::factory()->create();
        $user->companies()->attach($own->id, ['role' => 'owner', 'status' => 'active']);
        $job = Job::factory()->create(['company_id' => $own->id, 'created_by' => $user->id, 'employer_id' => null]);
        Job::factory()->create(['company_id' => $other->id, 'created_by' => $user->id, 'employer_id' => null]);
        $uri = 'https://partner.example/callback';
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Partner', [$uri], false);
        $verifier = str_repeat('x', 64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $client->id, 'redirect_uri' => $uri, 'response_type' => 'code',
                'scope' => 'partner:jobs:read', 'state' => 'random-state',
                'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
            ]))->assertOk()->assertViewIs('oauth.authorize');
        $response = $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);
        $this->assertSame('random-state', $params['state']);
        $body = ['grant_type' => 'authorization_code', 'client_id' => $client->id,
            'redirect_uri' => $uri, 'code' => $params['code'], 'code_verifier' => $verifier];
        $this->postJson('/oauth/token', array_replace($body, ['code_verifier' => str_repeat('y', 64)]))->assertStatus(400);
        $issued = $this->postJson('/oauth/token', $body)->assertOk()->json();
        $this->postJson('/oauth/token', $body)->assertStatus(400);
        $this->withToken($issued['access_token'])->getJson("/api/v1/partner/companies/{$own->id}/jobs")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $job->id);
        $this->getJson("/api/v1/partner/companies/{$other->id}/jobs")->assertForbidden();
        $this->getJson('/api/v1/partner/status')->assertForbidden();
        $user->companies()->updateExistingPivot($own->id, ['status' => 'suspended']);
        $this->getJson("/api/v1/partner/companies/{$own->id}/jobs")->assertForbidden();
        $refresh = ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $issued['refresh_token']];
        $renewed = $this->postJson('/oauth/token', $refresh)->assertOk()->json();
        $this->postJson('/oauth/token', $refresh)->assertStatus(400);
        $this->withToken($issued['access_token'])->getJson("/api/v1/partner/companies/{$own->id}/jobs")->assertUnauthorized();
        DB::transaction(fn () => app(SessionSecurity::class)->revoke(User::query()->lockForUpdate()->findOrFail($user->id)));
        $this->withToken($renewed['access_token'])->getJson("/api/v1/partner/companies/{$own->id}/jobs")->assertUnauthorized();
    }
}


class StrictCsrfForTest extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
