<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SocialSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['google', 'github', 'facebook', 'linkedin-openid', 'x'] as $driver) {
            $slug = $driver === 'linkedin-openid' ? 'linkedin' : $driver;
            config(["services.$driver.client_id" => 'test', "services.$driver.client_secret" => 'test',
                "services.$driver.redirect" => "http://localhost/social/$slug/callback"]);
        }
    }

    public static function providers(): array
    {
        return [
            ['google', 'google'], ['github', 'github'], ['facebook', 'facebook'],
            ['linkedin', 'linkedin-openid'], ['x', 'x'],
        ];
    }

    private function completeCallback(string $slug, string $driver, string $subject = 'subject')
    {
        $state = session('state');
        // Provider email is deliberately absent: signup remains possible.
        $identity = (new SocialUser)->map(['id' => $subject]);
        Socialite::shouldReceive('driver')->with($driver)->once()->andReturn(new class($identity) {
            public function __construct(private SocialUser $identity) {}
            public function user() { return $this->identity; }
        });

        return $this->get(route('social.callback', ['provider' => $slug, 'code' => 'code', 'state' => $state]));
    }

    private function linkFromMail(): string
    {
        $message = Mail::getSymfonyTransport()->messages()->last()->getOriginalMessage();
        preg_match('~https?://\S+~', $message->getTextBody(), $matches);

        return $matches[0];
    }

    #[DataProvider('providers')]
    public function test_signup_and_linked_login_with_local_email_proof(string $slug, string $driver): void
    {
        $this->get(route('register'))->assertOk()->assertSee(route('social.signup.start', $slug));
        $response = $this->post(route('social.signup.start', $slug))->assertRedirect();
        if ($slug === 'x') {
            $this->assertStringContainsString('code_challenge_method=S256', $response->headers->get('Location'));
        }
        $this->completeCallback($slug, $driver)->assertRedirect(route('social.signup.email'));
        $this->assertDatabaseCount('users', 0);
        $this->get(route('social.signup.finish'))->assertForbidden();
        $this->post(route('social.signup.send'), ['email' => 'new@example.com'])->assertRedirect();
        $link = $this->linkFromMail();
        $pending = session('social.signup');
        $this->withSession(['social.signup' => null])->get($link)->assertForbidden();
        $this->withSession(['social.signup' => $pending])->get($link)->assertRedirect(route('social.signup.finish'));
        $this->get($link)->assertForbidden();
        $this->post(route('social.signup.store'), [
            'name' => 'New Candidate', 'email' => 'attacker@example.com',
            'password' => 'safe-password-123', 'password_confirmation' => 'safe-password-123',
        ])->assertForbidden();
        $this->post(route('social.signup.store'), [
            'name' => 'New Candidate', 'email' => 'new@example.com', 'password' => 'safe-password-123',
            'password_confirmation' => 'safe-password-123', 'is_platform_admin' => true, 'role' => 'owner',
        ])->assertRedirect(route('jobs.index'));
        $user = User::where('email', 'new@example.com')->sole();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->is_platform_admin);
        $this->assertDatabaseCount('company_memberships', 0);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id,
            'provider' => $slug, 'provider_user_id' => hash('sha256', 'subject')]);
        $this->assertAuthenticatedAs($user);
        $this->delete(route('logout'))->assertRedirect();
        // A verified and linked identity can now sign in without local password.
        $this->withSession(['social.intent' => ['provider' => $slug, 'purpose' => 'login',
            'expires_at' => now()->addMinute()->timestamp], 'state' => 'second-state']);
        $this->completeCallback($slug, $driver)->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_signup_rejects_existing_email_and_stale_or_wrong_provider_callbacks(): void
    {
        $user = User::factory()->create();
        $this->post(route('social.signup.start', 'google'))->assertRedirect();
        $state = session('state');
        $this->get(route('social.callback', ['provider' => 'facebook', 'state' => $state, 'code' => 'code']))
            ->assertSessionHasErrors('social');
        $this->get(route('social.callback', ['provider' => 'google', 'state' => $state, 'code' => 'code']))
            ->assertSessionHasErrors('social');
        $this->post(route('social.signup.start', 'google'))->assertRedirect();
        $this->completeCallback('google', 'google')->assertRedirect(route('social.signup.email'));
        $this->post(route('social.signup.send'), ['email' => $user->email])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('social_accounts', 0);
        $this->travel(16)->minutes();
        $this->get(route('social.signup.email'))->assertForbidden();
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_existing_subject_cannot_be_registered_again_or_linked_to_another_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = new \App\Models\SocialAccount;
        $account->forceFill(['user_id' => $owner->id, 'provider' => 'google',
            'provider_user_id' => hash('sha256', 'subject')])->saveOrFail();
        $this->post(route('social.signup.start', 'google'))->assertRedirect();
        $this->completeCallback('google', 'google')->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->actingAs($other, 'web')->withSession(['auth.password_confirmed_at' => time(),
            'social.intent' => ['provider' => 'google', 'purpose' => 'link', 'user_id' => $other->id,
                'version' => (int) $other->auth_version, 'expires_at' => now()->addMinute()->timestamp],
            'state' => 'link-state']);
        $this->completeCallback('google', 'google')->assertSessionHasErrors('social');
        $this->assertDatabaseCount('social_accounts', 1);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $owner->id]);
        $this->assertAuthenticatedAs($other);
    }

    public function test_instagram_not_exposed_as_general_consumer_login(): void
    {
        $this->post('/social/instagram/signup')->assertNotFound();
        $this->post('/social/instagram/login')->assertNotFound();
    }
}
