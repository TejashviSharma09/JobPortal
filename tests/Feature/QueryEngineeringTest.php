<?php

namespace Tests\Feature;

use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QueryEngineeringTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_page_loads_one_employer_query_and_only_card_fields(): void
    {
        $this->withoutVite();
        for ($i = 0; $i < 3; $i) {
            $employer = Employer::factory()->for(User::factory())->create();
            Job::factory()->count(5)->for($employer)->create(['category' => 'IT']);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get(route('jobs.index', ['category' => 'IT']))->assertOk();
            $jobs = $response->viewData('jobs');
            $this->assertSame(15, $jobs->total());
            $this->assertCount(15, $jobs);

            foreach ($jobs as $job) {
                $this->assertTrue($job->relationLoaded('employer'));
                $this->assertArrayNotHasKey('description', $job->getAttributes());
            }

            $employerQueries = collect(DB::getQueryLog())->filter(
                fn ($entry) => preg_match('/\bfrom\s["`]?employers["`]?/i', $entry['query']) === 1,
            );
            $this->assertCount(1, $employerQueries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_applicant_cursor_is_scoped_and_does_not_repeat_records(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $employer = Employer::factory()->for($owner)->create();
        $job = Job::factory()->for($employer)->create();
        $anotherJob = Job::factory()->for($employer)->create();

        $ids = [];
        for ($i = 0; $i < 22; $i) {
            $ids[] = JobApplication::factory()->for($job)->for(User::factory())->create()->id;
        }
        JobApplication::factory()->for($anotherJob)->for(User::factory())->create();

        $this->actingAs($owner);
        $response = $this->get(route('employer-job-post.applications', $job))->assertOk();
        $page = $response->viewData('applications');
        $this->assertInstanceOf(CursorPaginator::class, $page);
        $this->assertSame(array_slice(array_reverse($ids), 0, 10), $page->pluck('id')->all());
        $this->assertNotNull($page->nextPageUrl());

        // An insert before the cursor must not shift records on the next page.
        JobApplication::factory()->for($job)->for(User::factory())->create();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $next = $this->get($page->nextPageUrl())->assertOk()->viewData('applications');
            $this->assertSame(array_slice(array_reverse($ids), 10, 10), $next->pluck('id')->all());

            foreach ($next as $application) {
                $this->assertSame($job->id, $application->job_id);
                $this->assertTrue($application->relationLoaded('user'));
            }

            $applicationQueries = collect(DB::getQueryLog())->filter(
                fn ($entry) => preg_match('/\bfrom\s["`]?job_applications["`]?/i', $entry['query']) === 1,
            );
            $this->assertCount(1, $applicationQueries);
            $this->assertStringNotContainsString('count(', strtolower($applicationQueries->first()['query']));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_query_indexes_are_installed(): void
    {
        $jobs = collect(Schema::getIndexes('job_listings'))->keyBy('name');
        $applications = collect(Schema::getIndexes('job_applications'))->keyBy('name');

        $this->assertSame(['deleted_at', 'category', 'created_at', 'id'], $jobs['jp_jobs_category_idx']['columns']);
        $this->assertSame(['job_id', 'user_id'], $applications['jp_apps_job_user_unique']['columns']);
        $this->assertTrue($applications['jp_apps_job_user_unique']['unique']);
        $this->assertFalse($applications->has('jp_apps_job_user_idx'));
        $this->assertSame(['job_id', 'id'], $applications['jp_apps_job_cursor_idx']['columns']);
    }

    public function test_profiling_commands_run_against_test_database(): void
    {
        $job = Job::factory()->for(Employer::factory()->for(User::factory()))->create();
        $user = User::factory()->create();
        JobApplication::factory()->for($job)->for($user)->create();

        $this->artisan('jobs:profile-queries', ['--job-id' => $job->id, '--offset' => 0])
            ->assertSuccessful();
        $this->artisan('jobs:audit-compensation', ['--batch' => 1])
            ->assertSuccessful();
    }
}