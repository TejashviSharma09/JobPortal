<?php

namespace Tests\Feature;

use App\Actions\JobLifecycle;
use App\Actions\SubmitJobApplication;
use App\Actions\TransitionApplicationStatus;
use App\Actions\WithdrawJobApplication;
use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationSubmitted;
use App\Events\JobClosed;
use App\Events\JobPublished;
use App\Exceptions\DuplicateApplicationException;
use App\Models\ApplicationStatusHistory;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationConfirmation;
use App\Notifications\RecruiterApplicationReceived;
use Illuminate\Auth\Access\AuthorizationException;
// use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\FreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class RecruitmentDomainEventsTest extends TestCase
{
    // No test-wide transaction: observe the actual outer transaction commit.
    // use DatabaseMigrations;
    use FreshDatabase;

    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([JobPublished::class, JobClosed::class, ApplicationSubmitted::class, ApplicationStatusChanged::class] as $type) {
            Event::listen($type, function ($event): void {
                $this->assertSame(0, DB::transactionLevel());
                $this->events[] = $event;
            });
        }
        Storage::fake('private');
    }

    private function job(User $owner, bool $draft = false): Job
    {
        $factory = Job::factory()->for(Employer::factory()->for($owner));
        return ($draft ? $factory->draft() : $factory)->create();
    }

    private function submit(User $candidate, Job $job): JobApplication
    {
        return app(SubmitJobApplication::class)->execute($candidate, $job, [
            'expected_salary' => 50000,
        ], UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'));
    }

    public function test_publication_waits_for_outer_commit_and_rollback_discards_event(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner, true);
        DB::beginTransaction();
        try {
            app(JobLifecycle::class)->publish($owner, $job, null);
            $this->assertCount(0, $this->events);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(JobStatus::Draft, $job->fresh()->status);
        $this->assertCount(0, $this->events);

        DB::transaction(function () use ($owner, $job) {
            app(JobLifecycle::class)->publish($owner, $job, null);
            $this->assertCount(0, $this->events);
        });
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(JobPublished::class, $this->events[0]);
        $this->assertSame($job->id, $this->events[0]->jobId);
        app(JobLifecycle::class)->close($owner, $job);
        $this->assertInstanceOf(JobClosed::class, $this->events[1]);
        $this->assertSame('manual', $this->events[1]->reason);

        try {
            app(JobLifecycle::class)->close($owner, $job);
            $this->fail('A repeated close must be rejected.');
        } catch (ValidationException) {
            $this->assertCount(2, $this->events);
        }
    }

    public function test_submission_notifies_only_authorized_recipients_and_duplicate_emits_nothing(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $company = $job->company()->firstOrFail();
        $candidate = User::factory()->create();
        $active = User::factory()->create();
        $suspended = User::factory()->create();
        $viewer = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $foreignOwner = User::factory()->create();
        $this->job($foreignOwner);

        foreach ([
            [$active, 'recruiter', 'active'],
            [$suspended, 'recruiter', 'suspended'],
            [$viewer, 'viewer', 'active'],
            [$unverified, 'recruiter', 'active'],
        ] as [$user, $role, $status]) {
            $company->users()->attach($user->id, ['role' => $role, 'status' => $status]);
        }

        $application = $this->submit($candidate, $job);
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(ApplicationSubmitted::class, $this->events[0]);
        $this->assertSame($application->statusHistory()->sole()->id, $this->events[0]->historyId);
        $confirmation = $candidate->notifications()->sole();
        $this->assertSame(ApplicationConfirmation::class, $confirmation->type);
        $this->assertSame([
            'application_id' => $application->id,
            'message' => 'Your application was submitted.',
        ], $confirmation->data);

        foreach ([$owner, $active] as $recipient) {
            $notification = $recipient->notifications()->sole();
            $this->assertSame(RecruiterApplicationReceived::class, $notification->type);
            $this->assertSame([
                'company_id' => $company->id,
                'job_id' => $job->id,
                'message' => 'A new application was received.',
            ], $notification->data);
        }
        foreach ([$suspended, $viewer, $unverified, $foreignOwner] as $recipient) {
            $this->assertFalse($recipient->notifications()->exists());
        }

        try {
            $this->submit($candidate, $job);
            $this->fail('Expected duplicate rejection.');
        } catch (DuplicateApplicationException) {
            $this->assertCount(1, $this->events);
            $this->assertDatabaseCount('notifications', 3);
        }
    }

    public function test_status_history_and_withdrawal_emit_only_for_real_transitions(): void
    {
        $owner = User::factory()->create();
        $candidate = User::factory()->create();
        $application = JobApplication::factory()->for($this->job($owner))->for($candidate)->create();
        $action = app(TransitionApplicationStatus::class);
        DB::beginTransaction();
        try {
            $action->execute($owner, $application, ApplicationStatus::Applied, ApplicationStatus::UnderReview);
            $this->assertCount(0, $this->events);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(ApplicationStatus::Applied, $application->fresh()->status);
        $this->assertCount(1, $application->statusHistory()->get());
        $this->assertCount(0, $this->events);

        $action->execute($owner, $application, ApplicationStatus::Applied, ApplicationStatus::UnderReview);
        app(WithdrawJobApplication::class)->execute($candidate, $application);
        app(WithdrawJobApplication::class)->execute($candidate, $application);
        $this->assertCount(2, $this->events);
        foreach ($this->events as $event) {
            $this->assertInstanceOf(ApplicationStatusChanged::class, $event);
            $this->assertDatabaseHas('application_status_histories', [
                'id' => $event->historyId,
                'job_application_id' => $application->id,
                'from_status' => $event->fromStatus,
                'to_status' => $event->toStatus,
            ]);
        }
        $this->assertSame('under_review', $this->events[0]->toStatus);
        $this->assertSame('withdrawn', $this->events[1]->toStatus);
    }

    public function test_unauthorized_actions_do_not_emit(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $draft = $this->job($owner, true);
        $published = Job::factory()
            ->for($draft->employer()->firstOrFail())
            ->create();
            
        $application = JobApplication::factory()->for($published)->create();
        foreach ([
            fn () => app(JobLifecycle::class)->publish($outsider, $draft, null),
            fn () => app(JobLifecycle::class)->close($outsider, $published),
            fn () => $this->submit($outsider, $draft),
            fn () => app(TransitionApplicationStatus::class)->execute($outsider, $application, ApplicationStatus::Applied, ApplicationStatus::UnderReview),
            fn () => app(WithdrawJobApplication::class)->execute($outsider, $application),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Expected authorization failure.');
            } catch (AuthorizationException) {
                $this->assertCount(0, $this->events);
            }
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_archive_closure_emits_only_after_archive_commit(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        DB::transaction(function () use ($job) {
            $locked = Job::query()->lockForUpdate()->findOrFail($job->id);
            app(JobLifecycle::class)->retirePublicationForArchive($locked, now());
            $locked->delete();
            $this->assertCount(0, $this->events);
        });
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(JobClosed::class, $this->events[0]);
        $this->assertSame('archive', $this->events[0]->reason);
        $this->assertSame(JobStatus::Closed, Job::withTrashed()->findOrFail($job->id)->status);
    }

    public function test_history_failure_does_not_emit_submission_or_leave_cv(): void
    {
        $job = $this->job(User::factory()->create());
        ApplicationStatusHistory::creating(fn () => throw new RuntimeException('Simulated failure'));
        try {
            $this->submit(User::factory()->create(), $job);
            $this->fail('Expected history failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure', $exception->getMessage());
        }
        $this->assertCount(0, $this->events);
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('pending_cv_uploads', 0);
        $this->assertEmpty(Storage::disk('private')->allFiles('cvs'));
    }

    public function test_listener_failure_does_not_reverse_committed_submission(): void
    {
        Event::listen(ApplicationSubmitted::class, fn () => throw new RuntimeException('Listener failed'));
        $job = $this->job(User::factory()->create());
        $application = $this->submit(User::factory()->create(), $job);

        $this->assertCount(1, $this->events);
        $this->assertDatabaseHas('job_applications', ['id' => $application->id]);
        $this->assertDatabaseCount('pending_cv_uploads', 0);
        Storage::disk('private')->assertExists($application->cv_path);
    }
}
