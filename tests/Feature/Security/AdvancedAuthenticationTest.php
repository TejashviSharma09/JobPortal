<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Auth\SessionSecurity;
use App\Services\Auth\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdvancedAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function code(User $user): string
    {
        return (new Google2FA)->oathTotp($user->fresh()->two_factor_secret, intdiv(now()->timestamp, 30));
    }

    private function login(User $user, bool $remember = false)
    {
        return $this->post(route('auth.store'), [
            'email' => $user->email, 'password' => 'password', 'remember' => $remember,
        ]);
    }

    private function confirmed(User $user): void
    {
        $this->actingAs($user)->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('security.index'));
    }

    private function enroll(User $user): array
    {
        $this->confirmed($user);
        $this->post(route('security.two-factor.setup'))->assertRedirect(route('security.index'));
        $response = $this->post(route('security.two-factor.confirm'), ['code' => $this->code($user)])
            ->assertOk()->assertViewIs('security.recovery-codes')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->twoFactorEnabled());

        return $response->viewData('codes');
    }

    public function test_security_requires_recent_password_and_expired_confirmation_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->get(route('security.index'))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('security.index'))->assertRedirect(route('password.confirm'));
        $this->post(route('security.two-factor.setup'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect();
        $this->get(route('security.index'))->assertOk();
        $this->withSession(['auth.password_confirmed_at' => time() - 901])
            ->post(route('security.two-factor.setup'))->assertRedirect(route('password.confirm'));
    }

    public function test_enrollment_requires_the_setup_session_valid_code_and_encrypted_storage(): void
    {
        $user = User::factory()->create();
        $this->confirmed($user);
        $this->post(route('security.two-factor.setup'))->assertRedirect(route('security.index'));
        $user->refresh();
        $this->assertFalse($user->twoFactorEnabled());
        $this->assertNotSame($user->two_factor_secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->get(route('security.index'))->assertOk()->assertSee($user->two_factor_secret);
        $fingerprint = session(SessionSecurity::SETUP);
        $this->withSession([SessionSecurity::SETUP => 'other-session'])
            ->get(route('security.index'))->assertOk()->assertDontSee($user->two_factor_secret);
        $this->post(route('security.two-factor.confirm'), ['code' => $this->code($user)])
            ->assertSessionHasErrors('code');
        $this->withSession([SessionSecurity::SETUP => $fingerprint])
            ->post(route('security.two-factor.confirm'), ['code' => 'invalid'])
            ->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');
        $response = $this->post(route('security.two-factor.confirm'), ['code' => $this->code($user)])
            ->assertOk()->assertViewIs('security.recovery-codes');
        $codes = $response->viewData('codes');
        $this->assertCount(8, $codes);
        $user->refresh();
        $this->assertTrue($user->twoFactorEnabled());
        $this->assertSame(1, $user->auth_version);
        $this->assertNotContains($codes[0], $user->two_factor_recovery_codes);
        $this->assertStringNotContainsString($codes[0], DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes'));
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->toArray());
        $this->get(route('security.index'))->assertOk()->assertDontSee($codes[0]);
    }

    public function test_password_stage_stays_guest_and_totp_replay_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->enroll($user);
        $this->delete(route('logout'))->assertRedirect('/');
        $this->login($user, true)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('my-job-applications.index'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk();
        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(31)->seconds();
        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])
            ->assertRedirect()->assertCookieMissing(SessionSecurity::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->fresh()->auth_version, session(SessionSecurity::VERSION));
        $this->assertSame($user->id, session(SessionSecurity::MFA_USER));
        $this->assertNull(session(SessionSecurity::PENDING));
        $this->get(route('my-job-applications.index'))->assertOk();
    }

    public function test_recovery_codes_are_single_use_and_challenge_is_throttled(): void
    {
        $user = User::factory()->create();
        $codes = $this->enroll($user);
        $this->delete(route('logout'));
        $this->login($user)->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
        $this->delete(route('logout'));
        $this->login($user)->assertRedirect(route('two-factor.challenge'));
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_expired_or_missing_challenge_cannot_authenticate(): void
    {
        $user = User::factory()->create();
        $codes = $this->enroll($user);
        $this->delete(route('logout'));
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('auth.create'));
        $this->login($user);
        $this->travel(6)->minutes();
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('auth.create'));
        $this->assertGuest();
        $this->assertCount(8, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_reset_invalidates_password_stage_without_disabling_two_factor(): void
    {
        $user = User::factory()->create();
        $codes = $this->enroll($user);
        $this->delete(route('logout'));
        $this->login($user);
        $pending = session(SessionSecurity::PENDING);
        $this->post(route('password.update'), [
            'email' => $user->email, 'token' => Password::broker()->createToken($user->fresh()),
            'password' => 'new-long-test-password', 'password_confirmation' => 'new-long-test-password',
        ])->assertRedirect(route('auth.create'));
        $this->assertTrue($user->fresh()->twoFactorEnabled());
        $this->withSession([SessionSecurity::PENDING => $pending])
            ->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('auth.create'));
        $this->assertGuest();
        $this->assertCount(8, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_remember_cookie_cannot_bypass_two_factor(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => app(TwoFactor::class)->secret(),
            'two_factor_confirmed_at' => now(), 'auth_version' => 1,
            'remember_token' => str_repeat('a', 60),
        ])->saveOrFail();
        $guard = SessionSecurity::guard();
        $cookie = implode('|', [$user->id, $user->remember_token, $guard->hashPasswordForCookie($user->password)]);
        $this->withCookie($guard->getRecallerName(), $cookie)
            ->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_ordinary_remember_cookie_can_establish_a_new_session_at_current_version(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['auth_version' => 2, 'remember_token' => str_repeat('b', 60)])->saveOrFail();
        $guard = SessionSecurity::guard();
        $cookie = implode('|', [$user->id, $user->remember_token, $guard->hashPasswordForCookie($user->password)]);
        $this->withCookie($guard->getRecallerName(), $cookie)
            ->get(route('profile.edit'))->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, session(SessionSecurity::VERSION));
    }

    public function test_revoke_other_sessions_rotates_version_and_preserves_current_device(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$user, $other] as $account) {
            DB::table('sessions')->insert([
                'id' => 'old-'.$account->id, 'user_id' => $account->id,
                'payload' => base64_encode('fixture'), 'last_activity' => now()->timestamp,
            ]);
        }
        $this->confirmed($user);
        $this->delete(route('security.sessions.revoke'))->assertRedirect(route('security.index'));
        $fresh = $user->fresh();
        $this->assertSame(1, $fresh->auth_version);
        $this->assertNotSame($user->remember_token, $fresh->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'old-'.$user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'old-'.$other->id]);
        $this->get(route('security.index'))->assertOk();
        $this->actingAs($fresh)->withSession([SessionSecurity::VERSION => 0])
            ->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_replacing_codes_and_disabling_mfa_require_a_current_factor(): void
    {
        $user = User::factory()->create();
        $oldCodes = $this->enroll($user);
        $this->post(route('security.two-factor.recovery'), ['code' => 'invalid'])->assertSessionHasErrors('code');
        $response = $this->post(route('security.two-factor.recovery'), ['code' => $oldCodes[0]])
            ->assertOk()->assertViewIs('security.recovery-codes');
        $updated = $response->viewData('codes');
        $this->assertNotSame($oldCodes, $updated);
        $this->assertCount(8, $user->fresh()->two_factor_recovery_codes);
        $this->travel(61)->seconds();
        $this->delete(route('security.two-factor.disable'), ['code' => $oldCodes[1]])
            ->assertSessionHasErrors('code');
        $this->delete(route('security.two-factor.disable'), ['code' => $updated[0]])
            ->assertRedirect(route('security.index'));
        $this->assertFalse($user->fresh()->twoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
        $this->assertSame(3, $user->fresh()->auth_version);
        $this->assertAuthenticatedAs($user);
    }
}
