<?php

namespace Tests\Feature\Security;

use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class IdentityBaselineTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Candidate',
            'email' => 'candidate@example.test',
            'password' => 'long-test-password',
            'password_confirmation' => 'long-test-password',
        ], $overrides);
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
    }

    public function test_registration_ignores_privilege_and_identity_fields(): void
    {
        Notification::fake();

        $this->post(route('register.store'), $this->registration([
            'role' => 'admin', 'is_admin' => true, 'is_platform_admin' => true, 'company_id' => 999,
            'user_id' => 999, 'email_verified_at' => now()->toDateTimeString(),
        ]))->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'candidate@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('long-test-password', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->is_platform_admin);
        $this->assertDatabaseCount('employers', 0);
        $this->assertDatabaseCount('company_memberships', 0);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_password_that_looks_like_a_hash_is_still_hashed(): void
    {
        Notification::fake();
        $password = Hash::make('short');
        $this->post(route('register.store'), $this->registration([
            'password' => $password, 'password_confirmation' => $password,
        ]))->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'candidate@example.test')->firstOrFail();
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertFalse(Hash::check('short', $user->password));
    }

    public function test_registration_rejects_duplicates_and_invalid_password(): void
    {
        User::factory()->create(['email' => 'candidate@example.test']);
        $this->post(route('register.store'), $this->registration())
            ->assertSessionHasErrors('email');

        $this->post(route('register.store'), $this->registration([
            'email' => 'other@example.test', 'password' => 'short', 'password_confirmation' => 'wrong',
        ]))->assertSessionHasErrors('password');

        $oversize = str_repeat('é', 37);
        $this->post(route('register.store'), $this->registration([
            'email' => 'other@example.test', 'password' => $oversize, 'password_confirmation' => $oversize,
        ]))->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_authentication_pages_render_and_password_reset_has_no_referrer(): void
    {
        $this->withoutVite();
        $this->get(route('auth.create'))->assertOk();
        $this->get(route('register'))->assertOk();
        $this->get(route('password.request'))->assertOk();
        $this->get(route('password.reset', ['token' => 'example-token', 'email' => 'candidate@example.test']))
            ->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('example-token');
    }

    public function test_unverified_account_cannot_access_private_recruitment_routes(): void
    {
        $this->withoutVite();
        $user = User::factory()->unverified()->create();
        $job = Job::factory()->create();
        $application = JobApplication::factory()->for($job)->create();

        $this->actingAs($user);
        $this->get(route('verification.notice'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('my-job-applications.index'))->assertRedirect(route('verification.notice'));
        $this->post(route('job.application.store', $job))->assertRedirect(route('verification.notice'));
        $this->get(route('job-applications.cv.download', $application))->assertRedirect(route('verification.notice'));
        $this->get(route('employer-job-post.index'))->assertRedirect(route('verification.notice'));
        $this->post(route('employer.store'))->assertRedirect(route('verification.notice'));
        $this->delete(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_signed_verification_link_can_only_verify_its_owner_and_is_idempotent(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);

        $this->actingAs($other)->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);

        $this->actingAs($user)->get($url.'&tampered=1')->assertForbidden();
        $this->get($url)->assertRedirect();
        $verifiedAt = $user->fresh()->email_verified_at;
        $this->assertNotNull($verifiedAt);

        $this->get($url)->assertRedirect();
        $this->assertEquals($verifiedAt, $user->fresh()->email_verified_at);
    }

    public function test_expired_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_resend_is_throttled(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user);

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('verification.send'))->assertRedirect();
        }

        $this->post(route('verification.send'))->assertTooManyRequests();
        Notification::assertSentToTimes($user, VerifyEmail::class, 3);
    }

    public function test_email_change_requires_reverification_and_revokes_old_reset_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $oldLink = $this->verificationUrl($user);
        $oldEmail = $user->email;
        Password::broker()->createToken($user);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'changed@example.test',
            'current_password' => 'password',
        ])->assertRedirect(route('verification.notice'));

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $oldEmail]);
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);

        $this->get($oldLink)->assertForbidden();
        $this->get($this->verificationUrl($user->fresh()))->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_reset_request_has_same_response_for_unknown_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $message = 'If that email is registered, a password reset link will be sent.';

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()->assertSessionHas('success', $message);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertRedirect()->assertSessionHas('success', $message);
    }

    public function test_reset_token_is_single_use_and_remember_token_rotates(): void
    {
        $user = User::factory()->create();
        $previousRememberToken = $user->remember_token;
        $token = Password::broker()->createToken($user);
        $payload = [
            'email' => $user->email, 'token' => $token,
            'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password',
        ];

        $this->post(route('password.update'), $payload)->assertRedirect(route('auth.create'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('a-new-long-password', $user->fresh()->password));
        $this->assertNotSame($previousRememberToken, $user->fresh()->remember_token);

        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->post(route('auth.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->post(route('auth.store'), ['email' => $user->email, 'password' => 'a-new-long-password'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_and_expired_reset_tokens_do_not_change_password(): void
    {
        $user = User::factory()->create();
        $payload = [
            'email' => $user->email, 'token' => 'invalid',
            'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password',
        ];

        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
        $token = Password::broker()->createToken($user);
        $this->travel(61)->minutes();
        $this->post(route('password.update'), array_merge($payload, ['token' => $token]))
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_reset_revokes_existing_database_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach ([$user, $other] as $account) {
            \Illuminate\Support\Facades\DB::table('sessions')->insert([
                'id' => 'existing-'.$account->id,
                'user_id' => $account->id,
                'payload' => base64_encode('unused-fixture'),
                'last_activity' => now()->timestamp,
            ]);
        }

        $this->post(route('password.update'), [
            'email' => $user->email,
            'token' => Password::broker()->createToken($user),
            'password' => 'a-new-long-password',
            'password_confirmation' => 'a-new-long-password',
        ])->assertRedirect(route('auth.create'));

        $this->assertDatabaseMissing('sessions', ['id' => 'existing-'.$user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'existing-'.$other->id]);
    }

    public function test_password_reset_request_is_throttled(): void
    {
        Notification::fake();
        for ($i = 0; $i < 3; $i++) {
            $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertRedirect();
        }
        $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertTooManyRequests();
    }
}