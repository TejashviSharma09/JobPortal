<?php

namespace Tests\Feature\Api\V1;

use App\Enums\JobStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Employer;
use App\Models\Job;
use App\Models\Location;
use App\Models\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class PublicJobsTest extends TestCase
{
    use RefreshDatabase;

    private function job(Company $company, array $attributes = []): Job
    {
        return Job::factory()->create(array_replace([
            'company_id' => $company->id,
            'employer_id' => null,
            'category' => 'IT',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_list_is_versioned_filtered_paginated_and_stably_sorted(): void
    {
        $company = Company::factory()->create();
        $first = $this->job($company, ['title' => 'Laravel Beta']);
        $second = $this->job($company, ['title' => 'Laravel Alpha', 'published_at' => $first->published_at]);
        $this->job($company, ['title' => 'Unrelated', 'category' => 'Finance']);
        $this->job($company, ['title' => 'Laravel Draft', 'status' => JobStatus::Draft]);

        $response = $this->get('/api/v1/jobs?category=IT&search=Laravel&per_page=1&sort=newest&unknown=ignored')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta']);

        $next = $response->json('links.next');
        $this->assertStringContainsString('category=IT', $next);
        $this->assertStringContainsString('search=Laravel', $next);
        $this->assertStringContainsString('sort=newest', $next);
        $this->assertStringNotContainsString('unknown', $next);
        $this->get($next)->assertOk()->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('meta.current_page', 2)->assertJsonPath('links.next', null);

        $this->get('/api/v1/jobs?search=Laravel&sort=oldest')
            ->assertOk()->assertJsonPath('data.0.id', $first->id);
        $this->get('/api/v1/jobs?search=Laravel&sort=title')
            ->assertOk()->assertJsonPath('data.0.id', $second->id);
        $this->get('/api/v1/jobs?search=Laravel&page=3&per_page=1')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 2);
    }

    public function test_detail_and_collection_expose_only_versioned_public_fields(): void
    {
        $company = Company::factory()->create();
        $location = Location::factory()->create(['city' => 'Jaipur']);
        $category = Category::factory()->create(['name' => 'IT']);
        $skill = Skill::factory()->create(['name' => 'Laravel']);
        $job = $this->job($company, [
            'location_id' => $location->id,
            'category_id' => $category->id,
            'description' => 'Build APIs',
            'salary_min' => '50000.00',
            'salary_max' => '75000.00',
            'currency' => 'INR',
            'salary_period' => 'monthly',
        ]);
        $job->skills()->attach($skill->id);

        $response = $this->get('/api/v1/jobs/'.$job->id)->assertOk()
            ->assertJsonPath('data.id', $job->id)
            ->assertJsonPath('data.company.name', $company->name)
            ->assertJsonPath('data.location.city', 'Jaipur')
            ->assertJsonPath('data.category.name', 'IT')
            ->assertJsonPath('data.salary.min', '50000.00')
            ->assertJsonPath('data.salary.legacy_amount', null)
            ->assertJsonPath('data.salary.currency', 'INR')
            ->assertJsonPath('data.salary.period', 'monthly')
            ->assertJsonPath('data.description', 'Build APIs')
            ->assertJsonPath('data.skills.0', ['id' => $skill->id, 'name' => 'Laravel'])
            ->assertJsonPath('data.links.self', route('api.v1.jobs.show', $job->id));

        $data = $response->json('data');
        $this->assertSame([
            'id', 'title', 'company', 'category', 'location', 'experience', 'employment_type',
            'work_arrangement', 'salary', 'published_at', 'expires_at', 'links', 'description', 'skills',
        ], array_keys($data));
        $this->assertSame(['id', 'name'], array_keys($data['company']));
        $this->assertSame(['id', 'name'], array_keys($data['skills'][0]));

        $this->get('/api/v1/jobs?skills[]='.$skill->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $job->id)
            ->assertJsonMissingPath('data.0.description')->assertJsonMissingPath('data.0.skills');
        $this->get('/api/v1/jobs?currency=INR&salary_period=monthly&salary_from=65000')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->get('/api/v1/jobs?currency=INR&salary_period=monthly&salary_from=80000')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_private_and_unresolved_jobs_are_invisible_even_to_recruiters(): void
    {
        $employer = Employer::factory()->create();
        $company = $employer->company;
        $visible = $this->job($company);
        $hidden = [
            $this->job($company, ['status' => JobStatus::Draft]),
            $this->job($company, ['status' => JobStatus::PendingApproval]),
            $this->job($company, ['status' => JobStatus::Rejected]),
            $this->job($company, ['status' => JobStatus::Scheduled, 'published_at' => null]),
            $this->job($company, ['status' => JobStatus::Closed, 'closed_at' => now()]),
            $this->job($company, ['status' => JobStatus::Expired]),
            $this->job($company, ['expires_at' => now()->subSecond()]),
            $this->job($company, ['published_at' => now()->addDay()]),
            $this->job($company, ['moderation_blocked_at' => now()]),
            $this->job($company, ['company_id' => null]),
            $this->job(Company::factory()->create(), ['employer_id' => $employer->id]),
            tap($this->job($company), fn (Job $job) => $job->delete()),
        ];

        $this->get('/api/v1/jobs')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id);
        $this->actingAs($employer->user)->get('/api/v1/jobs')->assertOk()->assertJsonCount(1, 'data');

        foreach ($hidden as $job) {
            $this->get('/api/v1/jobs/'.$job->id)->assertNotFound()
                ->assertJsonPath('error.code', 'not_found');
        }
        $this->get('/api/v1/jobs/'.$visible->id)->assertOk();
    }

    public function test_errors_are_json_without_accept_header_and_web_remains_unchanged(): void
    {
        $this->get('/api/v1/jobs?per_page=51&page=0&sort=salary&salary_from=10')
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => [
                'per_page', 'page', 'sort', 'currency', 'salary_period',
            ]]]);
        $this->get('/api/v1/jobs?sort[]=newest')->assertUnprocessable();
        $this->get('/api/v1/jobs?min_salary=100&max_salary=50')
            ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['max_salary']]]);
        $this->get('/api/v1/jobs/not-an-id')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->get('/api/v2/jobs')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $response = $this->post('/api/v1/jobs')->assertStatus(405)
            ->assertJsonPath('error.code', 'method_not_allowed');
        $this->assertStringContainsString('GET', $response->headers->get('Allow'));

        $this->withoutVite()->get('/jobs')->assertOk()->assertViewIs('jobs.index');
        $this->get('/jobs?category=invalid')->assertRedirect(route('jobs.index'));
    }

    public function test_unexpected_errors_do_not_expose_debug_information(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/test-error', fn () => throw new RuntimeException('sensitive internal message'));
        $this->get('/api/v1/test-error')->assertStatus(500)
            ->assertJsonPath('error.code', 'server_error')
            ->assertDontSee('sensitive internal message')
            ->assertJsonMissingPath('trace');
    }

    public function test_public_api_is_throttled(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->get('/api/v1/jobs')->assertOk();
        }
        $this->get('/api/v1/jobs')->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'too_many_requests');
    }
}
