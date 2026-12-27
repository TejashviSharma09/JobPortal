<?php

namespace Tests\Feature;

use App\Actions\JobLifecycle;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CvStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JobLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, string $role = 'recruiter', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function job(Company $company, array $attributes = []): Job
    {
        return Job::factory()->create(array_merge([
            'company_id' => $company->id, 'employer_id' => null,
        ], $attributes));
    }

    private function payload(Company $company, array $extra = []): array
    {
        return array_merge([
            'company_id' => $company->id, 'title' => 'New draft job', 'description' => 'Build applications',
            'location' => 'Jaipur', 'salary' => 50000, 'experience' => 'senior', 'category' => 'IT',
        ], $extra);
    }

    public function test_new_job_is_draft_and_payload_cannot_publish_it(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $this->actingAs($recruiter)->post(route('employer-job-post.store'), $this->payload($company, [
            'status' => 'published', 'published_at' => now()->toDateTimeString(),
            'closed_at' => now()->toDateTimeString(), 'expires_at' => now()->addDay()->toDateTimeString(),
        ]))->assertRedirect();
        $job = Job::where('title', 'New draft job')->sole();
        $this->assertSame(JobStatus::Draft, $job->status);
        $this->assertNull($job->published_at);
        $this->assertNull($job->expires_at);
        $this->assertNull($job->closed_at);

        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->get(route('employer-job-post.index', ['company_id' => $company->id]))
            ->assertOk()->assertSee('New draft job')->assertSee('Submit for approval');
        $this->put(route('employer-job-post.update', $job), $this->payload($company, [
            'title' => 'Edited draft', 'status' => 'published',
        ]))->assertRedirect();
        $this->assertSame(JobStatus::Draft, $job->fresh()->status);
    }

    public function test_publish_close_and_invalid_transitions(): void
    {
        $this->withoutVite();
        $this->freezeTime();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $job = Job::factory()->draft()->create(['company_id' => $company->id, 'employer_id' => null]);

        $this->actingAs($owner)->patchJson(route('employer-job-post.close', $job))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson(route('employer-job-post.publish', $job), [
            'expires_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertUnprocessable()->assertJsonValidationErrors('expires_at');
        $this->patch(route('employer-job-post.publish', $job), [
            'expires_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $job->refresh();
        $this->assertSame(JobStatus::Published, $job->status);
        $this->assertNotNull($job->published_at);
        $this->assertNotNull($job->expires_at);
        $this->get(route('jobs.show', $job))->assertOk();
        $this->patchJson(route('employer-job-post.publish', $job))
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        // Closing must work even if the job has applicants.
        JobApplication::factory()->for($job)->create();
        $this->patch(route('employer-job-post.close', $job))->assertRedirect();
        $job->refresh();
        $this->assertSame(JobStatus::Closed, $job->status);
        $this->assertNotNull($job->closed_at);
        $this->assertDatabaseCount('job_applications', 1);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->patchJson(route('employer-job-post.close', $job))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson(route('employer-job-post.publish', $job))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_public_list_search_detail_related_and_apply_are_filtered(): void
    {
        $this->withoutVite();
        $this->freezeTime();
        $company = Company::factory()->create();
        $main = $this->job($company, ['title' => 'Open anchor']);
        $related = $this->job($company, ['title' => 'Open related']);
        $draft = $this->job($company, ['status' => JobStatus::Draft, 'published_at' => null, 'title' => 'Hidden draft']);
        $closed = $this->job($company, ['status' => JobStatus::Closed, 'closed_at' => now(), 'title' => 'Hidden closed']);
        $expired = $this->job($company, ['expires_at' => now(), 'title' => 'Hidden expired by deadline']);
        $storedExpired = $this->job($company, ['status' => JobStatus::Expired, 'title' => 'Hidden expired status']);
        $archived = $this->job($company, ['title' => 'Hidden archived']);
        $archived->delete();
        $unresolved = Job::factory()->create(['company_id' => null, 'employer_id' => null, 'title' => 'Hidden unresolved']);
        $future = $this->job($company, ['published_at' => now()->addDay(), 'title' => 'Hidden future']);

        $ids = $this->get(route('jobs.index'))->assertOk()->viewData('jobs')->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$main->id, $related->id], $ids);
        $this->assertSame(0, $this->get(route('jobs.index', ['search' => 'Hidden']))->assertOk()->viewData('jobs')->total());
        $relatedIds = $this->get(route('jobs.show', $main))->assertOk()->viewData('relatedJobs')->pluck('id')->all();
        $this->assertSame([$related->id], $relatedIds);
        $this->actingAs(User::factory()->create());
        foreach ([$draft, $closed, $expired, $storedExpired, $unresolved, $future] as $hidden) {
            $this->get(route('jobs.show', $hidden))->assertNotFound();
            $this->get(route('job.application.create', $hidden))->assertForbidden();
            $this->post(route('job.application.store', $hidden), [
                'expected_salary' => 50000, 'cv' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
            ])->assertForbidden();
        }
        $this->get(route('jobs.show', $archived))->assertNotFound();
        $this->get(route('job.application.create', $archived))->assertNotFound();
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertSame(JobStatus::Expired, $expired->effectiveStatus());
    }

    public function test_expiry_hides_job_at_exact_deadline_without_scheduler(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->startOfMinute());
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $job = Job::factory()->draft()->create(['company_id' => $company->id, 'employer_id' => null]);
        $this->actingAs($owner)->patch(route('employer-job-post.publish', $job), [
            'expires_at' => now()->addMinute()->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $this->get(route('jobs.show', $job))->assertOk();
        $this->travel(1)->minutes();
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->assertSame(JobStatus::Expired, $job->fresh()->effectiveStatus());
        $this->patchJson(route('employer-job-post.close', $job))->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_foreign_suspended_and_viewer_members_cannot_publish_or_close(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $draft = Job::factory()->draft()->create(['company_id' => $company->id, 'employer_id' => null]);
        $published = $this->job($company);

        foreach ([$this->member($other, 'owner'), $this->member($company, 'recruiter', 'suspended'),
                  $this->member($company, 'viewer'), User::factory()->create()] as $actor) {
            $this->actingAs($actor)->patch(route('employer-job-post.publish', $draft))->assertForbidden();
            $this->patch(route('employer-job-post.close', $published))->assertForbidden();
        }
        $this->assertSame(JobStatus::Draft, $draft->fresh()->status);
        $this->assertSame(JobStatus::Published, $published->fresh()->status);
        $this->actingAs($owner)->patch(route('employer-job-post.publish', $draft))->assertRedirect();
    }

    public function test_archive_and_restore_never_republish_and_history_survives(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $job = $this->job($company);
        $candidate = User::factory()->create();
        $application = JobApplication::factory()->for($job)->for($candidate)->create();

        $this->actingAs($owner)->delete(route('employer-job-post.destroy', $job))->assertRedirect();
        $this->assertSoftDeleted($job);
        $this->assertSame(JobStatus::Closed, $job->fresh()->status);
        $this->patch(route('employer-job-post.restore', $job))->assertRedirect();
        $this->assertNotSoftDeleted($job);
        $this->assertSame(JobStatus::Closed, $job->fresh()->status);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->get(route('employer-job-post.applications', $job))->assertOk();
        $this->actingAs($candidate)->get(route('my-job-applications.index'))->assertOk()->assertSee('Closed');
        $this->assertModelExists($application);
    }

    public function test_submission_rechecks_job_after_upload_and_compensates_on_closure(): void
    {
        Storage::fake('private');
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $job = $this->job($company);
        $candidate = User::factory()->create();

        // Deterministic interleaving before the submission lock (not a
        // real concurrent MySQL-session test).
        $this->partialMock(CvStorageService::class, function ($mock) use ($owner, $job) {
            $mock->shouldReceive('upload')->once()->andReturnUsing(function ($file, $jobId) use ($owner, $job) {
                $path = (new CvStorageService())->upload($file, $jobId);
                app(JobLifecycle::class)->close($owner, $job);
                return $path;
            });
        });

        $this->actingAs($candidate)->post(route('job.application.store', $job), [
            'expected_salary' => 50000, 'cv' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
        ])->assertForbidden();
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertEmpty(Storage::disk('private')->allFiles('cvs'));
        $this->assertSame(JobStatus::Closed, $job->fresh()->status);
    }

    public function test_legacy_backfill_preserves_visibility_history_and_timestamps(): void
    {
        // Fresh migrations already installed the columns/index. These draft
        // fixtures emulate rows present immediately before the backfill.
        $company = Company::factory()->create();
        $legacy = Job::factory()->draft()->create([
            'company_id' => $company->id, 'employer_id' => null, 'created_at' => now()->subDays(10),
        ]);
        $archive = Job::factory()->draft()->create(['company_id' => $company->id, 'employer_id' => null]);
        $archive->delete();
        $unresolved = Job::factory()->draft()->create(['company_id' => null, 'employer_id' => null]);
        $application = JobApplication::factory()->for($legacy)->create();

        $migration = require database_path('migrations/2026_12_24_080423_add_job_lifecycle_to_job_listings.php');
        $migration->up();

        $legacy->refresh();
        $this->assertSame(JobStatus::Published, $legacy->status);
        $this->assertTrue($legacy->published_at->equalTo($legacy->created_at));
        $this->assertNull($legacy->expires_at);
        $this->assertSame(JobStatus::Closed, $archive->fresh()->status);
        $this->assertTrue($archive->fresh()->closed_at->equalTo($archive->fresh()->deleted_at));
        $this->assertSame(JobStatus::Draft, $unresolved->fresh()->status);
        $this->assertModelExists($application);
        $this->assertTrue(Schema::hasIndex('job_listings', 'jp_jobs_lifecycle_public_idx'));
        $this->assertSame([$legacy->id], Job::publiclyVisible()->pluck('id')->all());
    }
}