<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationStatusHistory;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CvStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ApplicationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_replace([
            'expected_salary' => 50000,
            'cv' => UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'),
        ], $extra);
    }

    public function test_submit_records_history_and_claims_upload_then_withdraw_is_permanent(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $candidate = User::factory()->create();
        $this->actingAs($candidate)->post(route('job.application.store', $job), $this->payload([
            'expected_salary_currency' => 'inr', 'expected_salary_period' => 'monthly',
            'status' => 'shortlisted', 'user_id' => $owner->id, 'cv_path' => 'spoofed',
        ]))->assertRedirect(route('my-job-applications.index'));
        $application = JobApplication::sole();
        $this->assertSame(ApplicationStatus::Applied, $application->status);
        $this->assertEquals($candidate->id, $application->user_id);
        $this->assertSame('INR', $application->expected_salary_currency);
        $this->assertSame('50000.00', $application->expected_salary_amount);
        $this->assertDatabaseCount('pending_cv_uploads', 0);
        $this->assertDatabaseHas('application_status_histories', [
            'job_application_id' => $application->id, 'actor_id' => $candidate->id,
            'from_status' => null, 'to_status' => 'applied',
        ]);
        Storage::disk('private')->assertExists($application->cv_path);
        $this->actingAs($owner)->get(route('job-applications.cv.download', $application))->assertDownload();
        $this->actingAs($candidate)->patch(route('my-job-applications.withdraw', $application))->assertRedirect();
        $this->patch(route('my-job-applications.withdraw', $application))->assertRedirect();
        $application->refresh();
        $this->assertSame(ApplicationStatus::Withdrawn, $application->status);
        $this->assertNotNull($application->withdrawn_at);
        $this->assertCount(2, $application->statusHistory()->get());
        $this->assertDatabaseHas('application_status_histories', [
            'job_application_id' => $application->id, 'actor_id' => $candidate->id,
            'from_status' => 'applied', 'to_status' => 'withdrawn',
        ]);
        $this->get(route('my-job-applications.index'))->assertOk()->assertSee('Withdrawn');
        $this->postJson(route('job.application.store', $job), $this->payload())->assertStatus(409);
        $this->assertDatabaseCount('job_applications', 1);
        Storage::disk('private')->assertExists($application->cv_path);
        $this->actingAs($owner)->get(route('job-applications.cv.download', $application))->assertForbidden();
    }

    public function test_foreign_candidate_cannot_withdraw_and_rejected_is_terminal(): void
    {
        $application = JobApplication::factory()->create(['status' => ApplicationStatus::Rejected]);
        $this->actingAs(User::factory()->create())->patch(route('my-job-applications.withdraw', $application))->assertForbidden();
        $this->actingAs($application->user)->patchJson(route('my-job-applications.withdraw', $application))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(ApplicationStatus::Rejected, $application->fresh()->status);
        $this->assertCount(1, $application->statusHistory()->get());
    }

    public function test_candidate_history_does_not_expose_other_salary_or_application(): void
    {
        $this->withoutVite();
        $job = Job::factory()->create();
        $candidate = User::factory()->create();
        $own = JobApplication::factory()->for($job)->for($candidate)->create(['expected_salary' => 12345]);
        JobApplication::factory()->for($job)->create(['expected_salary' => 98765]);
        $response = $this->actingAs($candidate)->get(route('my-job-applications.index'))->assertOk();
        $this->assertSame([$own->id], $response->viewData('applications')->pluck('id')->all());
        $response->assertDontSee('98,765')->assertDontSee('Average legacy asking salary');
    }

    public function test_history_failure_rolls_back_application_and_cleans_file(): void
    {
        Storage::fake('private');
        $job = Job::factory()->create();
        ApplicationStatusHistory::creating(fn () => throw new RuntimeException('Simulated history failure'));
        $this->actingAs(User::factory()->create())->post(route('job.application.store', $job), $this->payload())
            ->assertServerError();
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertDatabaseCount('application_status_histories', 0);
        $this->assertDatabaseCount('pending_cv_uploads', 0);
        $this->assertEmpty(Storage::disk('private')->allFiles('cvs'));
    }

    public function test_failed_withdrawal_history_keeps_original_state(): void
    {
        $application = JobApplication::factory()->create();
        ApplicationStatusHistory::creating(fn () => throw new RuntimeException('Simulated history failure'));
        $this->actingAs($application->user)->patch(route('my-job-applications.withdraw', $application))->assertServerError();
        $this->assertSame(ApplicationStatus::Applied, $application->fresh()->status);
        $this->assertNull($application->fresh()->withdrawn_at);
        $this->assertCount(1, $application->statusHistory()->get());
    }

    public function test_failed_cleanup_leaves_intent_for_retry_and_committed_file_is_never_removed(): void
    {
        Storage::fake('private');
        $job = Job::factory()->create();
        $service = app(CvStorageService::class);
        $path = $service->upload(UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'), $job->id);
        $this->assertDatabaseHas('pending_cv_uploads', ['path' => $path]);

        // Simulate a failing cleanup, retain the durable reservation.
        $mock = \Mockery::mock(CvStorageService::class)->makePartial();
        $mock->shouldReceive('reconcile')->once()->with($path)->andThrow(new RuntimeException('Storage unavailable'));
        $mock->cleanUp($path);
        $this->assertDatabaseHas('pending_cv_uploads', ['path' => $path]);
        $this->artisan('jobs:reconcile-cvs')->assertSuccessful();
        Storage::disk('private')->assertExists($path);
        $this->artisan('jobs:reconcile-cvs', ['--apply' => true])->assertFailed();
        $service->reconcile($path);
        Storage::disk('private')->assertMissing($path);
        $this->assertDatabaseCount('pending_cv_uploads', 0);

        $committed = $service->upload(UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'), $job->id);
        DB::transaction(function () use ($service, $job, $committed) {
            JobApplication::factory()->for($job)->create(['cv_path' => $committed]);
            $service->claim($committed);
        });
        $service->cleanUp($committed);
        Storage::disk('private')->assertExists($committed);
    }

    public function test_reconciliation_refuses_referenced_path_even_with_pending_intent(): void
    {
        Storage::fake('private');
        $job = Job::factory()->create();
        $path = 'cvs/jobs/'.$job->id.'/'.Str::uuid().'.pdf';
        Storage::disk('private')->put($path, 'private');
        JobApplication::factory()->for($job)->create(['cv_path' => $path]);
        DB::table('pending_cv_uploads')->insert(['path' => $path, 'created_at' => now()]);
        try {
            app(CvStorageService::class)->reconcile($path);
            $this->fail('Referenced file should never be deleted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('referenced', $exception->getMessage());
        }
        Storage::disk('private')->assertExists($path);
        $this->assertDatabaseHas('pending_cv_uploads', ['path' => $path]);
    }

    public function test_reconciliation_command_reports_partial_failure_and_leaves_unsafe_intent(): void
    {
        Storage::fake('private');
        $this->mock(\Illuminate\Contracts\Foundation\MaintenanceMode::class, function ($mock) {
            $mock->shouldReceive('active')->andReturn(true);
        });

        $job = Job::factory()->create();
        $service = app(CvStorageService::class);
        $abandoned = $service->upload(UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'), $job->id);
        $referenced = $service->upload(UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'), $job->id);
        JobApplication::factory()->for($job)->create(['cv_path' => $referenced]);

        $this->artisan('jobs:reconcile-cvs', ['--apply' => true, '--writers-paused' => true])
            ->expectsOutput('Processed: 1; failures: 1')
            ->assertFailed();
        Storage::disk('private')->assertMissing($abandoned);
        Storage::disk('private')->assertExists($referenced);
        $this->assertDatabaseMissing('pending_cv_uploads', ['path' => $abandoned]);
        $this->assertDatabaseHas('pending_cv_uploads', ['path' => $referenced]);
    }

    public function test_legacy_history_backfill_is_idempotent_and_does_not_invent_actor(): void
    {
        $job = Job::factory()->create();
        $candidate = User::factory()->create();
        $id = DB::table('job_applications')->insertGetId([
            'job_id' => $job->id, 'user_id' => $candidate->id, 'expected_salary' => 50000,
            'created_at' => now()->subDays(5),
        ]);
        $migration = require database_path('migrations/2026_12_24_085650_add_application_lifecycle.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('application_status_histories', 1);
        $this->assertDatabaseHas('application_status_histories', [
            'job_application_id' => $id, 'actor_id' => null,
            'to_status' => 'applied', 'source' => 'legacy_backfill',
        ]);
    }
}