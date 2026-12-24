<?php

namespace Tests\Feature\Security;

use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationBaselineTest extends TestCase
{
    use RefreshDatabase;

    public function test_employer_cannot_delete_another_employers_job(): void
    {
        // Arrange
        $owner = User::factory()->create();

        $employer = Employer::factory()
            ->for($owner)
            ->create();

        $job = Job::factory()
            ->for($employer)
            ->create();

        $otherUser = User::factory()->create();

        Employer::factory()
            ->for($otherUser)
            ->create();

        // Act
        $response = $this->actingAs($otherUser)
            ->delete(route('employer-job-post.destroy', $job));

        // Assert
        $response->assertForbidden();

        $this->assertNotSoftDeleted($job);
    }

    public function test_user_cannot_delete_another_users_application(): void
    {
        // Arrange
        $employer = Employer::factory()
            ->for(User::factory())
            ->create();

        $job = Job::factory()
            ->for($employer)
            ->create();

        $applicant = User::factory()->create();

        $application = JobApplication::factory()
            ->for($job)
            ->for($applicant)
            ->create();

        $otherUser = User::factory()->create();

        // Act
        $response = $this->actingAs($otherUser)
            ->delete(
                route('my-job-applications.destroy', $application)
            );

        // Assert
        $response->assertForbidden();

        $this->assertDatabaseHas('job_applications', [
            'id' => $application->id,
            'user_id' => $applicant->id,
        ]);
    }

    public function test_employer_can_delete_own_job(): void {
        $user = User::factory()->create();

        $employer = Employer::factory()
            ->for($user)
            ->create();

        $job = Job::factory()
            ->for($employer)
            ->create();

        $this->actingAs($user)
            ->delete(route('employer-job-post.destroy', $job))
            ->assertRedirect(route('employer-job-post.index', ['company_id' => $job->company_id]));

        $this->assertSoftDeleted($job);
    }

    public function test_user_can_withdraw_own_application(): void {
        $job = Job::factory()
            ->for(
                Employer::factory()->for(User::factory())
            )
            ->create();

        $user = User::factory()->create();

        $application = JobApplication::factory()
            ->for($job)
            ->for($user)
            ->create();

        $this->actingAs($user)
            ->delete(route(
                'my-job-applications.destroy',
                $application
            ))
            ->assertRedirect();

        $this->assertSame('withdrawn', $application->fresh()->status->value);
    }

    public function test_deleted_job_cannot_be_accessed(): void {
        $job = Job::factory()
            ->for(
                Employer::factory()->for(User::factory())
            )
            ->create();

        $job->delete();

        $this->get(route('jobs.show', $job))
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->get(route('job.application.create', $job))
            ->assertNotFound();
    }
}
