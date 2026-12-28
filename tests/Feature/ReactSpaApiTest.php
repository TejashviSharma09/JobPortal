<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReactSpaApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_anonymous_requests_cannot_access_spa_session(): void
    {
        $this->getJson('/api/v1/spa/session')->assertUnauthorized();
    }

    public function test_verified_candidate_session_is_scoped_to_its_own_profile(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user, 'web')->withSession([SessionSecurity::VERSION => (int) $user->auth_version]);

        $this->getJson('/api/v1/spa/session')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.roles', ['candidate']);
        $this->patchJson('/api/v1/spa/profile', ['headline' => 'Candidate', 'visibility' => 'private'])
            ->assertNoContent();
        $this->assertDatabaseHas('candidate_profiles', ['user_id' => $user->id, 'headline' => 'Candidate']);
        $this->getJson('/api/v1/spa/admin')->assertForbidden();
    }

    public function test_unverified_user_is_denied(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user, 'web')->withSession([SessionSecurity::VERSION => (int) $user->auth_version]);

        $this->getJson('/api/v1/spa/session')->assertForbidden();
    }

    public function test_outsider_cannot_read_company_recruitment(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $company = Company::query()->forceCreate(['name' => 'Other company', 'slug' => 'other-company']);
        $this->actingAs($user, 'web')->withSession([SessionSecurity::VERSION => (int) $user->auth_version]);

        $this->getJson('/api/v1/spa/companies/'.$company->id.'/jobs')->assertForbidden();
        $this->getJson('/api/v1/spa/companies/'.$company->id.'/applications')->assertForbidden();
        $this->getJson('/api/v1/spa/companies/'.$company->id.'/counts')->assertForbidden();
    }
}
