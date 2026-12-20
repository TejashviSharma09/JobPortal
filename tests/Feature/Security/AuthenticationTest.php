<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login(): void
    {
        $user = User::factory()->create();

        $this->post(route('auth.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_throttled(): void
    {
        $user = User::factory()->create();

        $credentials = [
            'email' => $user->email,
            'password' => 'incorrect',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('auth.store'), $credentials)
                ->assertSessionHasErrors('email');
        }

        $this->post(route('auth.store'), $credentials)
            ->assertTooManyRequests();

        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        $this->actingAs(User::factory()->create())
            ->delete(route('auth.destroy'))
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_guest_cannot_access_profile(): void
    {
        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'));
    }

    public function test_email_change_requires_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'new@example.com',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertEquals(
            $user->email,
            $user->fresh()->email
        );
    }

    public function test_email_change_with_password_succeeds(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'new@example.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals(
            'new@example.com',
            $user->fresh()->email
        );

        $this->assertNull($user->fresh()->email_verified_at);
    }
}