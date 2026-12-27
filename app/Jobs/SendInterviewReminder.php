<?php

namespace App\Jobs;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Models\Interview;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\InterviewReminder;
use App\Services\RecruitmentApplicationLocks;
use App\Services\RecruitmentNotificationDelivery;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendInterviewReminder implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $interviewId, public readonly int $revision) {}

    public function uniqueId(): string
    {
        return "{$this->interviewId}:{$this->revision}";
    }

    public function uniqueVia(): Repository
    {
        return Cache::store(config('recruitment.coordination_store'));
    }

    public function tags(): array
    {
        return ['recruitment', 'notifications', 'interview-reminder'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function handle(RecruitmentNotificationDelivery $delivery, RecruitmentApplicationLocks $locks): void
    {
        try {
            $source = Interview::find($this->interviewId);
            $application = $source ? JobApplication::find($source->job_application_id) : null;
            $job = $application ? Job::withTrashed()->tenantResolved()->find($application->job_id) : null;
            if (!$job || $job->trashed() || !$application) {
                return;
            }
            DB::transaction(function () use ($source, $application, $job, $delivery, $locks) {
                $job = $locks->job($job);
                $application = $locks->application($job, $application->id);
                $users = User::query()->whereKey([$application->user_id, $source->interviewer_id])
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $interview = $application->interviews()->whereKey($source->id)->lockForUpdate()->first();
                if (!$interview || $job->trashed() || $application->status !== ApplicationStatus::InterviewScheduled
                    || $interview->status !== InterviewStatus::Scheduled || $interview->revision !== $this->revision
                    || $interview->reminded_at || $interview->starts_at->lte(now())
                    || $interview->reminder_due_at->gt(now())) {
                    return;
                }

                $candidate = $users->get($application->user_id);
                $interviewer = $users->get($interview->interviewer_id);
                // A revoked organizer must not receive private notifications.
                foreach ([[$candidate, 'viewHistory'], [$interviewer, 'viewRecruitmentDetails']] as [$recipient, $ability]) {
                    if ($recipient && Gate::forUser($recipient)->allows($ability, $application)) {
                        $key = InterviewReminder::key($interview->id, $interview->revision, $recipient->id);
                        $delivery->databaseWithKey($recipient, new InterviewReminder($interview->id, $interview->revision), $key);
                    }
                }
                // Notification inserts and the completion marker commit together.
                $interview->reminded_at = now();
                if (!$interview->saveOrFail()) {
                    throw new RuntimeException('Unable to mark interview reminder delivered.');
                }
            }, 3);
        } catch (Throwable) {
            throw new RuntimeException('Interview reminder processing failed.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Interview reminder exhausted its attempts.');
    }
}
