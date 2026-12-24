<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Models\ApplicationStatusHistory;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class MinimalAtsTest extends TestCase
{
    use RefreshDatabase;

    private function transition(JobApplication $application, string $from, string $to, array $extra = [])
    {
        return $this->patchJson(route('job-applications.status.update', $application), array_merge([
            'expected_status' => $from, 'status' => $to,
        ], $extra));
    }

    public function test_recruiter_pipeline_audits_each_transition_and_candidate_sees_own_history(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['name' => 'Private Recruiter Name']);
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $application = JobApplication::factory()->for($job)->create();
        $other = JobApplication::factory()->for($job)->create();
        $this->actingAs($owner);
        $this->get(route('employer-job-post.applications', $job))->assertOk()->assertSee('Change status');
        $this->transition($application, 'applied', 'shortlisted')->assertUnprocessable();
        $this->transition($application, 'applied', 'under_review', ['actor_id' => $other->user_id])->assertRedirect();
        $this->transition($application, 'applied', 'rejected')->assertUnprocessable();
        $this->transition($application, 'under_review', 'shortlisted')->assertRedirect();
        $this->transition($application, 'shortlisted', 'rejected')->assertRedirect();
        $this->transition($application, 'rejected', 'under_review')->assertUnprocessable();
        $this->assertSame(ApplicationStatus::Rejected, $application->fresh()->status);
        $this->assertCount(4, $application->statusHistory()->get());
        foreach ([['applied', 'under_review'], ['under_review', 'shortlisted'], ['shortlisted', 'rejected']] as [$from, $to]) {
            $this->assertDatabaseHas('application_status_histories', [
                'job_application_id' => $application->id, 'actor_id' => $owner->id,
                'source' => 'recruiter', 'from_status' => $from, 'to_status' => $to,
            ]);
        }
        $this->get(route('my-job-applications.history', $application))->assertForbidden();
        $job->delete();
        $response = $this->actingAs($application->user)->get(route('my-job-applications.history', $application))
            ->assertOk()->assertSee('Shortlisted')->assertSee('Rejected')->assertDontSee('Private Recruiter Name');
        $this->assertCount(4, $response->viewData('history'));
        $this->assertNotNull($response->viewData('history')->first()->occurred_at);
        $this->assertArrayNotHasKey('actor_id', $response->viewData('history')->first()->getAttributes());
        $this->get(route('my-job-applications.history', $other))->assertForbidden();
    }

    public function test_only_active_recruiting_members_can_transition_and_archives_are_read_only(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $employer = Employer::factory()->for($owner)->create();
        $job = Job::factory()->for($employer)->create();
        $application = JobApplication::factory()->for($job)->create();
        $foreign = Employer::factory()->create()->user;
        $viewer = User::factory()->create();
        $suspended = User::factory()->create();
        $recruiter = User::factory()->create();
        $employer->company->users()->attach($viewer, ['role' => 'viewer', 'status' => 'active']);
        $employer->company->users()->attach($suspended, ['role' => 'recruiter', 'status' => 'suspended']);
        $employer->company->users()->attach($recruiter, ['role' => 'recruiter', 'status' => 'active']);
        foreach ([$foreign, $viewer, $suspended, $application->user] as $actor) {
            $this->actingAs($actor);
            $this->transition($application, 'applied', 'under_review', ['company_id' => $employer->company_id])->assertForbidden();
            $this->get(route('employer-job-post.applications', $job))->assertForbidden();
        }
        $this->actingAs($recruiter);
        $this->transition($application, 'applied', 'withdrawn')->assertUnprocessable();
        $this->transition($application, 'applied', 'not_a_status')->assertUnprocessable();
        $job->status = JobStatus::Closed;
        $job->closed_at = now();
        $job->save();
        $this->transition($application, 'applied', 'under_review')->assertRedirect();
        $job->delete();
        $this->get(route('employer-job-post.applications', $job))->assertOk()->assertDontSee('Change status');
        $this->transition($application, 'under_review', 'shortlisted')->assertForbidden();
        $this->assertCount(2, $application->statusHistory()->get());
    }

    public function test_withdrawal_wins_against_stale_recruiter_form(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $application = JobApplication::factory()->for($job)->create();
        $this->actingAs($application->user)->patch(route('my-job-applications.withdraw', $application))->assertRedirect();
        $this->actingAs($owner);
        $this->transition($application, 'applied', 'under_review')->assertUnprocessable();
        $this->transition($application, 'withdrawn', 'rejected')->assertUnprocessable();
        $this->assertSame(ApplicationStatus::Withdrawn, $application->fresh()->status);
        $this->assertCount(2, $application->statusHistory()->get());
    }

    public function test_history_failure_rolls_back_recruiter_transition(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $application = JobApplication::factory()->for($job)->create();
        ApplicationStatusHistory::creating(fn () => throw new RuntimeException('Simulated history failure'));
        $this->actingAs($owner);
        $this->transition($application, 'applied', 'under_review')->assertServerError();
        $this->assertSame(ApplicationStatus::Applied, $application->fresh()->status);
        $this->assertCount(1, $application->statusHistory()->get());
    }

    public function test_company_counts_and_effective_job_filters_are_tenant_scoped(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $employer = Employer::factory()->for($owner)->create();
        $job = Job::factory()->for($employer)->create(['title' => 'Unique platform role']);
        $expired = Job::factory()->for($employer)->create(['expires_at' => now()->subMinute()]);
        $archived = Job::factory()->for($employer)->draft()->create();
        $archived->delete();
        $foreign = Job::factory()->create(['title' => 'Unique platform role']);
        JobApplication::factory()->for($job)->count(2)->create();
        JobApplication::factory()->for($archived)->create(['status' => ApplicationStatus::Rejected]);
        JobApplication::factory()->for($foreign)->count(3)->create(['status' => ApplicationStatus::Shortlisted]);
        $this->actingAs($owner);
        $response = $this->get(route('employer-job-post.index', ['company_id' => $employer->company_id, 'status' => 'expired']))->assertOk();
        $this->assertSame([$expired->id], $response->viewData('jobs')->pluck('id')->all());
        $counts = $response->viewData('counts');
        $this->assertSame(3, $counts['jobs']);
        $this->assertSame(3, $counts['applications']);
        $this->assertSame(2, $counts['statuses']['applied']);
        $this->assertSame(1, $counts['statuses']['rejected']);
        $this->assertSame(0, $counts['statuses']['shortlisted']);
        $this->assertSame([$job->id], $this->get(route('employer-job-post.index', ['search' => 'Unique platform role', 'status' => 'published']))
            ->assertOk()->viewData('jobs')->pluck('id')->all());
        $this->assertSame([$archived->id], $this->get(route('employer-job-post.index', ['archive' => 'archived']))
            ->assertOk()->viewData('jobs')->pluck('id')->all());
        $this->get(route('employer-job-post.index', ['company_id' => $foreign->company_id]))->assertForbidden();
        $this->getJson(route('employer-job-post.index', ['status' => 'invalid']))->assertUnprocessable();
    }

    public function test_applicant_status_filter_preserves_cursor_and_scope(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $ids = JobApplication::factory()->for($job)->count(12)->create(['status' => ApplicationStatus::UnderReview])->pluck('id')->all();
        JobApplication::factory()->for($job)->create();
        JobApplication::factory()->create(['status' => ApplicationStatus::UnderReview]);
        $this->actingAs($owner);
        $page = $this->get(route('employer-job-post.applications', ['job' => $job, 'status' => 'under_review']))
            ->assertOk()->viewData('applications');
        $this->assertSame(array_slice(array_reverse($ids), 0, 10), $page->pluck('id')->all());
        $this->assertStringContainsString('status=under_review', $page->nextPageUrl());
        $next = $this->get($page->nextPageUrl())->assertOk()->viewData('applications');
        $this->assertSame(array_slice(array_reverse($ids), 10), $next->pluck('id')->all());
    }
}
