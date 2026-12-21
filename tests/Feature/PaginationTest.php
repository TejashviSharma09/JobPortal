<?php

namespace Tests\Feature;

use App\Models\Employer;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_jobs_are_paginated_with_filters(): void
    {
        $this->withoutVite();

        $employer = Employer::factory()
            ->for(User::factory())
            ->create();

        Job::factory()->count(16)
            ->for($employer)
            ->create(['category' => 'IT']);

        $this->get(route('jobs.index', ['category' => 'IT']))
            ->assertOk()
            ->assertViewHas('jobs', fn ($jobs) =>
                $jobs->count() === 15
                && $jobs->total() === 16
                && str_contains($jobs->nextPageUrl(), 'category=IT')
            );
    }

    public function test_other_employer_cannot_view_applicants(): void
    {
        $job = Job::factory()
            ->for(Employer::factory()->for(User::factory()))
            ->create();

        $employer = Employer::factory()
            ->for(User::factory())
            ->create();

        $this->actingAs($employer->user)
            ->get(route('employer-job-post.applications', $job))
            ->assertForbidden();
    }
}