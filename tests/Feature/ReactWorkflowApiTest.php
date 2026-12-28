<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReactWorkflowApiTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(): User
    {
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user, 'web')->withSession([SessionSecurity::VERSION => (int) $user->auth_version]);
        return $user;
    }

    public function test_candidate_history_write_and_read_is_session_scoped(): void
    {
        $this->candidate();
        $this->postJson('/api/v1/spa/candidate-history/education', [
            'institution' => 'Test College', 'qualification' => 'BSc', 'started_on' => '2018-01-01', 'ended_on' => '2021-01-01',
        ])->assertNoContent();
        $this->getJson('/api/v1/spa/candidate/history')->assertOk()->assertJsonPath('data.education.0.first', 'Test College');
    }

    public function test_outsider_cannot_manage_company_or_moderate_platform(): void
    {
        $this->candidate();
        $company = Company::query()->forceCreate(['name' => 'Other company', 'slug' => 'other-company']);
        $this->getJson('/api/v1/spa/companies/'.$company->id.'/manage')->assertForbidden();
        $this->getJson('/api/v1/spa/companies/'.$company->id.'/members')->assertForbidden();
        $this->getJson('/api/v1/spa/admin/jobs')->assertForbidden();
        $this->patchJson('/api/v1/spa/admin/companies/'.$company->id.'/verification', ['verified'=>true, 'revision'=>1])->assertForbidden();
        $this->assertNull($company->fresh()->verified_at);
    }

    public function test_untrusted_spa_origin_is_not_accepted_for_external_return(): void
    {
        config(['spa.frontend_url' => 'https://attacker@example.org']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        \App\Services\Auth\SpaFrontend::url('/jobs');
    }
}
