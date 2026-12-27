<?php

namespace Tests\Feature;

use App\Actions\SubmitJobApplication;
use App\Events\ApplicationSubmitted;
use App\Events\CommittedEvents;
use App\Jobs\GenerateRecruitmentReport;
use App\Jobs\SendApplicationConfirmation;
use App\Mail\ApplicationConfirmationMail;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\RecruitmentReport;
use App\Models\User;
use App\Notifications\ApplicationConfirmation;
use App\Notifications\RecruiterApplicationReceived;
use App\Services\CompanyRecruitmentQueries;
// use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\FreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RecruitmentDatabaseQueueTest extends TestCase
{
    // Real commits and a real database queue, not an outer test transaction.
    // use DatabaseMigrations;
    use FreshDatabase;


    protected function setUp(): void
    {
        parent::setUp();
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => null,
            'queue.connections.database.after_commit' => true,
            'queue.connections.database.retry_after' => 150,
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => config('database.default'),
            'cache.default' => 'database',
            'recruitment.confirmation_mailer' => 'array',
        ]);
        Mail::fake();
        Storage::fake('private');
    }

    private function job(User $owner): Job
    {
        return Job::factory()->for(Employer::factory()->for($owner))->create();
    }

    private function submit(Job $job, User $candidate): JobApplication
    {
        return app(SubmitJobApplication::class)->execute($candidate, $job, ['expected_salary' => 50000],
            UploadedFile::fake()->create('private-resume.pdf', 50, 'application/pdf'));
    }

    private function work(string $queue): void
    {
        // Artisan's actual database queue worker reserves, deserializes and executes one job.
        Artisan::call('queue:work', [
            'connection' => 'database', '--queue' => $queue, '--once' => true,
            '--sleep' => 0, '--timeout' => 75, '--tries' => 5,
        ]);
    }

    public function test_committed_event_pushes_only_scalar_payload_and_rollback_does_not_push(): void
    {
        Queue::fake();
        $job = $this->job(User::factory()->create());
        DB::transaction(function () use ($job) {
            CommittedEvents::dispatch(new ApplicationSubmitted(1, $job->id, $job->company_id, 1));
            Queue::assertNothingPushed();
        });
        Queue::assertPushedOn('notifications', SendApplicationConfirmation::class);

        Queue::fake();
        DB::beginTransaction();
        try {
            CommittedEvents::dispatch(new ApplicationSubmitted(2, $job->id, $job->company_id, 2));
            Queue::assertNothingPushed();
        } finally {
            DB::rollBack();
        }
        Queue::assertNothingPushed();
    }

    public function test_real_worker_delivers_once_on_replay_and_rechecks_recipient_membership(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $candidate = User::factory()->create();
        $revoked = User::factory()->create();
        $foreign = User::factory()->create();
        $this->job($foreign);
        $company = $job->company()->firstOrFail();
        $company->users()->attach($revoked->id, ['role' => 'recruiter', 'status' => 'active']);

        $application = $this->submit($job, $candidate);
        $historyId = $application->statusHistory()->sole()->id;
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('notifications', 0);
        Mail::assertNothingSent();

        $payload = DB::table('jobs')->sole()->payload;
        $this->assertStringNotContainsString($candidate->email, $payload);
        $this->assertStringNotContainsString($candidate->name, $payload);
        $this->assertStringNotContainsString($application->cv_path, $payload);
        $this->assertStringNotContainsString('private-resume.pdf', $payload);

        $company->users()->updateExistingPivot($revoked->id, ['status' => 'suspended']);
        $this->work('notifications');
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(ApplicationConfirmation::class, $candidate->notifications()->sole()->type);
        $this->assertSame(RecruiterApplicationReceived::class, $owner->notifications()->sole()->type);
        $this->assertFalse($revoked->notifications()->exists());
        $this->assertFalse($foreign->notifications()->exists());
        Mail::assertSent(ApplicationConfirmationMail::class, fn ($mail) => $mail->hasTo($candidate->email));
        $this->assertDatabaseCount('recruitment_mail_deliveries', 1);
        $this->assertNotNull(DB::table('recruitment_mail_deliveries')->sole()->sent_at);

        SendApplicationConfirmation::dispatch($application->id, $job->id, $company->id, $historyId)
            ->onQueue('notifications');
        $this->work('notifications');
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('recruitment_mail_deliveries', 1);
        Mail::assertSentCount(1);
    }

    public function test_notification_fake_and_deleted_application_are_handled(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $candidate = User::factory()->create();
        $application = $this->submit($job, $candidate);
        Notification::assertNothingSent();
        $this->work('notifications');
        Notification::assertSentTo($candidate, ApplicationConfirmation::class);
        Notification::assertSentTo($owner, RecruiterApplicationReceived::class);

        $missingId = (int) JobApplication::max('id') + 1;
        SendApplicationConfirmation::dispatch(
            $missingId,
            $job->id,
            $job->company_id,
            $application->statusHistory()->sole()->id
        )->onQueue('notifications');
        $this->work('notifications');
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        Mail::assertSentCount(1);
    }

    public function test_mail_failure_releases_job_and_retry_preserves_database_notifications(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $candidate = User::factory()->create();
        $this->submit($job, $candidate);
        // Intentionally disallow the configured mail transport.
        config(['recruitment.confirmation_mailer' => 'log']);
        $this->work('notifications');
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertNull(DB::table('recruitment_mail_deliveries')->sole()->sent_at);
        $this->assertSame(1, (int) DB::table('jobs')->sole()->attempts);
        Mail::assertNothingSent();

        // Advance queue availability rather than sleeping for the configured backoff.
        DB::table('jobs')->where('queue', 'notifications')->update(['available_at' => now()->timestamp]);
        config(['recruitment.confirmation_mailer' => 'array']);
        $this->work('notifications');
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertNotNull(DB::table('recruitment_mail_deliveries')->sole()->sent_at);
        Mail::assertSentCount(1);
    }

    public function test_report_worker_exports_only_own_company_and_denies_foreign_access(): void
    {
        $owner = User::factory()->create();
        $foreign = User::factory()->create();
        $job = $this->job($owner);
        $foreignJob = $this->job($foreign);
        JobApplication::factory()->for($job)->create();
        JobApplication::factory()->for($foreignJob)->count(3)->create();

        $this->actingAs($foreign)->postJson(route('recruitment-reports.store', $job->company_id))->assertForbidden();
        $created = $this->actingAs($owner)->postJson(route('recruitment-reports.store', $job->company_id))
            ->assertAccepted()->assertJsonPath('status', 'pending');
        $report = RecruitmentReport::findOrFail($created->json('id'));
        $this->getJson(route('recruitment-reports.show', $report))->assertOk()->assertJsonPath('status', 'pending');
        $this->get(route('recruitment-reports.download', $report))->assertNotFound();
        $this->work('reports');
        $report->refresh();
        $this->assertSame('completed', $report->status);
        $this->assertStringContainsString("applications,1\n", Storage::disk('private')->get($report->path));
        $this->assertStringNotContainsString("applications,3\n", Storage::disk('private')->get($report->path));
        $this->get(route('recruitment-reports.download', $report))->assertDownload();
        $this->actingAs($foreign)->getJson(route('recruitment-reports.show', $report))->assertForbidden();
        $this->get(route('recruitment-reports.download', $report))->assertForbidden();

        $path = $report->path;
        GenerateRecruitmentReport::dispatch($report->id)->onQueue('reports');
        $this->work('reports');
        $this->assertSame($path, $report->fresh()->path);
        $this->assertCount(1, Storage::disk('private')->allFiles('reports/recruitment'));
        $job->company()->firstOrFail()->users()->updateExistingPivot($owner->id, ['status' => 'suspended']);
        $this->actingAs($owner)->get(route('recruitment-reports.download', $report))->assertForbidden();
    }

    public function test_revoked_requester_cancels_report_before_processing(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $id = $this->actingAs($owner)->postJson(route('recruitment-reports.store', $job->company_id))
            ->assertAccepted()->json('id');
        $job->company()->firstOrFail()->users()->updateExistingPivot($owner->id, ['status' => 'suspended']);
        $this->work('reports');
        $this->assertSame('cancelled', RecruitmentReport::findOrFail($id)->status);
        $this->assertEmpty(Storage::disk('private')->allFiles('reports/recruitment'));
    }

    public function test_real_failed_report_and_queue_retry(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $id = $this->actingAs($owner)->postJson(route('recruitment-reports.store', $job->company_id))
            ->assertAccepted()->json('id');
        // Simulate worker arriving at the final allowed attempt; no waiting for backoff.
        DB::table('jobs')->where('queue', 'reports')->update(['attempts' => 4]);
        $queries = $this->mock(CompanyRecruitmentQueries::class);
        $queries->shouldReceive('companyCounts')->once()->andThrow(new RuntimeException('private test failure marker'));
        $this->work('reports');

        $this->assertDatabaseCount('jobs', 0);
        $failed = DB::table('failed_jobs')->sole();
        $this->assertStringNotContainsString('private test failure marker', $failed->exception);
        $this->assertSame('failed', RecruitmentReport::findOrFail($id)->status);
        $this->assertEmpty(Storage::disk('private')->allFiles('reports/recruitment'));
        $this->app->forgetInstance(CompanyRecruitmentQueries::class);

        $this->assertSame(0, Artisan::call('queue:retry', ['id' => [$failed->uuid]]));
        $this->assertDatabaseCount('jobs', 1);
        $this->work('reports');
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $report = RecruitmentReport::findOrFail($id);
        $this->assertSame('completed', $report->status);
        Storage::disk('private')->assertExists($report->path);
    }
}
