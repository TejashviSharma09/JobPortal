<?php

namespace Tests\Feature;

use App\Actions\JobLifecycle;
use App\Enums\JobStatus;
use App\Events\JobExpired;
use App\Events\JobPublished;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class JobApprovalLifecycleTest extends TestCase
{
    use FreshDatabase;

    private function member(Company $company, string $role, string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function draft(Company $company, array $attributes = []): Job
    {
        return Job::factory()->draft()->create(array_merge([
            'company_id' => $company->id, 'employer_id' => null,
        ], $attributes));
    }

    private function submit(User $actor, Job $job): Job
    {
        $this->actingAs($actor)->patch(route('employer-job-post.submit-review', $job))->assertRedirect();

        return $job->fresh();
    }

    public function test_recruiter_submits_owner_approves_and_stale_clients_cannot_bypass_review(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company, 'recruiter');
        $owner = $this->member($company, 'owner');
        $job = $this->draft($company, ['description' => 'Confidential pending description']);
        $this->actingAs($recruiter)->patchJson(route('employer-job-post.publish', $job))->assertForbidden();
        $job = $this->submit($recruiter, $job);
        $this->assertSame(JobStatus::PendingApproval, $job->status);
        $this->assertEquals($recruiter->id, $job->submitted_by);
        $this->assertNotNull($job->review_version);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->get(route('job.application.create', $job))->assertForbidden();
        $this->get(route('employer-job-post.edit', $job))->assertForbidden();
        $this->patchJson(route('employer-job-post.publish', $job), ['review_version' => $job->review_version])->assertForbidden();
        $this->patchJson(route('employer-job-post.reject', $job), [
            'reason' => 'Needs changes', 'review_version' => $job->review_version,
        ])->assertForbidden();

        $this->actingAs($owner)->get(route('employer-job-post.preview', $job))->assertOk()
            ->assertSee('Confidential pending description')->assertSee('Approve and publish / schedule');
        $this->get(route('employer-job-post.edit', $job))->assertForbidden();
        $this->patchJson(route('employer-job-post.publish', $job))->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patch(route('employer-job-post.publish', $job), [
            'review_version' => $job->review_version, 'reviewed_by' => $recruiter->id,
        ])->assertRedirect();
        $job->refresh();
        $this->assertSame(JobStatus::Published, $job->status);
        $this->assertEquals($owner->id, $job->reviewed_by);
        $this->assertNotNull($job->reviewed_at);
        $this->assertNull($job->review_version);
        $this->get(route('jobs.show', $job))->assertOk();
        $this->actingAs($recruiter)->get(route('employer-job-post.edit', $job))->assertForbidden();
    }

    public function test_rejection_revision_and_resubmission_reject_stale_review_version(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company, 'recruiter');
        $admin = $this->member($company, 'admin');
        $job = $this->submit($recruiter, $this->draft($company));
        $oldVersion = $job->review_version;
        $this->actingAs($admin)->patchJson(route('employer-job-post.reject', $job), [
            'review_version' => $oldVersion, 'reason' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patch(route('employer-job-post.reject', $job), [
            'review_version' => $oldVersion, 'reason' => 'Clarify the role.',
        ])->assertRedirect();
        $job->refresh();
        $this->assertSame(JobStatus::Rejected, $job->status);
        $this->assertSame('Clarify the role.', $job->rejection_reason);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->actingAs($recruiter)->get(route('employer-job-post.edit', $job))->assertOk();
        $this->put(route('employer-job-post.update', $job), [
            'title' => 'Revised role', 'location' => 'Jaipur', 'salary' => 50000,
            'description' => 'Updated responsibilities', 'experience' => 'senior', 'category' => 'IT',
            'status' => 'published',
        ])->assertRedirect();
        $job = $this->submit($recruiter, $job);
        $this->assertNotSame($oldVersion, $job->review_version);
        $this->assertNull($job->rejection_reason);
        $this->actingAs($admin)->patchJson(route('employer-job-post.publish', $job), [
            'review_version' => $oldVersion,
        ])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(JobStatus::PendingApproval, $job->fresh()->status);
        $this->patch(route('employer-job-post.publish', $job), ['review_version' => $job->review_version])->assertRedirect();
        $this->assertSame(JobStatus::Published, $job->fresh()->status);
    }

    public function test_scheduled_publication_is_hidden_until_due_command_and_emits_once(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->startOfMinute());
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $job = $this->draft($company);
        $scheduled = now()->addMinutes(5);
        $expiry = $scheduled->copy()->addHour();
        $published = [];
        Event::listen(JobPublished::class, function (JobPublished $event) use (&$published) {
            $this->assertSame(0, DB::transactionLevel());
            $published[] = $event->jobId;
        });
        $this->actingAs($owner)->patchJson(route('employer-job-post.publish', $job), [
            'scheduled_publish_at' => $scheduled->format('Y-m-d\TH:i'),
            'expires_at' => $scheduled->format('Y-m-d\TH:i'),
        ])->assertUnprocessable()->assertJsonValidationErrors('expires_at');
        $this->patch(route('employer-job-post.publish', $job), [
            'scheduled_publish_at' => $scheduled->format('Y-m-d\TH:i'),
            'expires_at' => $expiry->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $job->refresh();
        $this->assertSame(JobStatus::Scheduled, $job->status);
        $this->assertSame([$job->id], $this->get(route('employer-job-post.index', [
            'company_id' => $company->id, 'status' => 'scheduled',
        ]))->assertOk()->viewData('jobs')->pluck('id')->all());
        $this->assertNull($job->published_at);
        $this->assertSame([], $published);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->get(route('employer-job-post.edit', $job))->assertForbidden();
        $this->artisan('jobs:publish-due')->assertSuccessful();
        $this->assertSame(JobStatus::Scheduled, $job->fresh()->status);

        $this->travel(5)->minutes();
        $this->get(route('jobs.show', $job))->assertNotFound();
        DB::beginTransaction();
        try {
            $this->assertTrue(app(JobLifecycle::class)->publishDue($job->id));
            $this->assertSame([], $published);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(JobStatus::Scheduled, $job->fresh()->status);
        $this->artisan('jobs:publish-due')->assertSuccessful();
        $this->artisan('jobs:publish-due')->assertSuccessful();
        $this->assertSame([$job->id], $published);
        $this->assertSame(JobStatus::Published, $job->fresh()->status);
        $this->get(route('jobs.show', $job))->assertOk();
        $this->travel(60)->minutes();
        $this->get(route('jobs.show', $job))->assertNotFound();
    }

    public function test_missed_schedule_expires_and_revoked_approver_requires_new_review(): void
    {
        $this->travelTo(now()->startOfMinute());
        $company = Company::factory()->create();
        $admin = $this->member($company, 'admin');
        $owner = $this->member($company, 'owner');
        $missed = $this->draft($company);
        $stale = $this->draft($company);
        $scheduled = now()->addMinute();
        $expiry = now()->addMinutes(2);
        $this->actingAs($admin)->patch(route('employer-job-post.publish', $missed), [
            'scheduled_publish_at' => $scheduled->format('Y-m-d\TH:i'),
            'expires_at' => $expiry->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $this->patch(route('employer-job-post.publish', $stale), [
            'scheduled_publish_at' => $scheduled->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $company->memberships()->where('user_id', $admin->id)->update(['status' => 'suspended']);
        Event::fake([JobExpired::class, JobPublished::class]);
        $this->travel(2)->minutes();
        $this->assertSame(JobStatus::Expired, $missed->fresh()->effectiveStatus());
        $this->artisan('jobs:publish-due')->assertSuccessful();
        $this->assertSame(JobStatus::Expired, $missed->fresh()->status);
        $this->assertNull($missed->fresh()->published_at);
        Event::assertDispatched(JobExpired::class, fn ($event) => $event->jobId === $missed->id);
        Event::assertNotDispatched(JobPublished::class);
        $stale->refresh();
        $this->assertSame(JobStatus::PendingApproval, $stale->status);
        $this->assertNull($stale->reviewed_by);
        $this->assertNotNull($stale->review_version);
        $this->actingAs($owner)->patch(route('employer-job-post.publish', $stale), [
            'review_version' => $stale->review_version,
        ])->assertRedirect();
        $this->assertSame(JobStatus::Published, $stale->fresh()->status);
    }

    public function test_cancellation_and_archive_restore_do_not_reactivate_schedules(): void
    {
        $this->travelTo(now()->startOfMinute());
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $recruiter = $this->member($company, 'recruiter');
        $pending = $this->submit($recruiter, $this->draft($company));
        $this->patch(route('employer-job-post.cancel-review', $pending), [
            'expected_status' => 'pending_approval', 'review_version' => $pending->review_version,
        ])->assertRedirect();
        $this->assertSame(JobStatus::Draft, $pending->fresh()->status);

        $scheduled = $this->draft($company);
        $schedule = ['scheduled_publish_at' => now()->addMinute()->format('Y-m-d\TH:i')];
        $this->actingAs($owner)->patch(route('employer-job-post.publish', $scheduled), $schedule)->assertRedirect();
        $firstVersion = $scheduled->fresh()->review_version;
        $cancel = ['expected_status' => 'scheduled', 'review_version' => $firstVersion];
        $this->actingAs($recruiter)->patchJson(route('employer-job-post.cancel-review', $scheduled), $cancel)->assertForbidden();
        $this->actingAs($owner)->patch(route('employer-job-post.cancel-review', $scheduled), $cancel)->assertRedirect();
        $this->assertSame(JobStatus::Draft, $scheduled->fresh()->status);
        $this->patch(route('employer-job-post.publish', $scheduled), $schedule)->assertRedirect();
        $this->patchJson(route('employer-job-post.cancel-review', $scheduled), $cancel)->assertUnprocessable();
        $this->delete(route('employer-job-post.destroy', $scheduled))->assertRedirect();
        $this->patch(route('employer-job-post.restore', $scheduled))->assertRedirect();
        $this->assertSame(JobStatus::Draft, $scheduled->fresh()->status);
        $this->assertNull($scheduled->fresh()->scheduled_publish_at);
        $this->travel(2)->minutes();
        $this->artisan('jobs:publish-due')->assertSuccessful();
        $this->assertSame(JobStatus::Draft, $scheduled->fresh()->status);
    }

    public function test_duplication_copies_catalogue_fields_but_not_lifecycle_or_applications(): void
    {
        $company = Company::factory()->create();
        $recruiter = $this->member($company, 'recruiter');
        $owner = $this->member($company, 'owner');
        $job = Job::factory()->create([
            'company_id' => $company->id, 'employer_id' => null, 'created_by' => $owner->id,
            'salary_min' => 50000, 'salary_max' => 80000, 'currency' => 'INR', 'salary_period' => 'annually',
        ]);
        JobApplication::factory()->for($job)->create();
        $this->actingAs($recruiter)->delete(route('employer-job-post.destroy', $job))->assertRedirect();
        $this->post(route('employer-job-post.duplicate', $job), [
            'company_id' => 999999, 'status' => 'published', 'created_by' => $owner->id,
        ])->assertRedirect();
        $copy = $company->jobs()->where('id', '!=', $job->id)->sole();
        $this->assertSame($job->title, $copy->title);
        $this->assertSame($job->description, $copy->description);
        $this->assertSame($job->compensationLabel(), $copy->compensationLabel());
        $this->assertSame(JobStatus::Draft, $copy->status);
        $this->assertEquals($recruiter->id, $copy->created_by);
        $this->assertNull($copy->published_at);
        $this->assertNull($copy->reviewed_by);
        $this->assertNull($copy->expires_at);
        $this->assertNull($copy->deleted_at);
        $this->assertSame(0, $copy->jobApplications()->count());
        $this->assertDatabaseCount('job_applications', 1);
        $this->get(route('jobs.show', $copy))->assertNotFound();
    }

    public function test_cross_company_and_inactive_members_cannot_review_duplicate_or_submit(): void
    {
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $draft = $this->draft($company);
        $job = $this->submit($owner, $this->draft($company));
        $foreign = $this->member(Company::factory()->create(), 'owner');
        $viewer = $this->member($company, 'viewer');
        $suspended = $this->member($company, 'admin', 'suspended');
        foreach ([$foreign, $viewer, $suspended] as $actor) {
            $this->actingAs($actor)->get(route('employer-job-post.preview', $job))->assertForbidden();
            $this->post(route('employer-job-post.duplicate', $job))->assertForbidden();
            $this->patch(route('employer-job-post.submit-review', $draft))->assertForbidden();
            $this->patchJson(route('employer-job-post.publish', $job), ['review_version' => $job->review_version])->assertForbidden();
            $this->patchJson(route('employer-job-post.reject', $job), [
                'review_version' => $job->review_version, 'reason' => 'Untrusted',
            ])->assertForbidden();
            $this->patchJson(route('employer-job-post.cancel-review', $job), [
                'expected_status' => 'pending_approval', 'review_version' => $job->review_version,
            ])->assertForbidden();
        }
        $this->assertSame(JobStatus::PendingApproval, $job->fresh()->status);
        $this->assertSame(JobStatus::Draft, $draft->fresh()->status);
    }
}
