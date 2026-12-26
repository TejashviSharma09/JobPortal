<?php

namespace App\Jobs;

use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationConfirmation;
use App\Notifications\RecruiterApplicationReceived;
use App\Services\RecruitmentNotificationDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendApplicationConfirmation implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;

    public function __construct(
        public readonly int $applicationId,
        public readonly int $jobId,
        public readonly ?int $companyId,
        public readonly int $historyId,
    ) {}

    public function tags(): array
    {
        return ['recruitment', 'notifications', 'application-confirmation'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping("application:{$this->applicationId}"))->releaseAfter(15)->expireAfter(120)];
    }

    public function handle(RecruitmentNotificationDelivery $delivery): void
    {
        try {
            $this->deliver($delivery);
        } catch (Throwable) {
            // failed_jobs stores the exception string; never attach raw transport/SQL errors.
            throw new RuntimeException('Application notification processing failed.');
        }
    }

    private function deliver(RecruitmentNotificationDelivery $delivery): void
    {
        $application = JobApplication::query()->whereKey($this->applicationId)
            ->where('job_id', $this->jobId)->first();
        if (!$application || !$application->statusHistory()->whereKey($this->historyId)
            ->whereNull('from_status')->where('to_status', 'applied')->exists()) {
            return;
        }

        $candidate = $application->user()->first();
        $candidateAllowed = $candidate && Gate::forUser($candidate)->allows('viewHistory', $application);
        if ($candidateAllowed) {
            $delivery->database($candidate, new ApplicationConfirmation($application->id), $application->id);
        }

        if ($this->companyId !== null) {
            $job = Job::withTrashed()->tenantResolved()->whereKey($this->jobId)
                ->where('company_id', $this->companyId)->first();
            $company = $job?->company()->first();
            if ($company) {
                $company->activeRecruiters()->chunkById(100, function ($recruiters) use ($job, $company, $delivery, $application) {
                    foreach ($recruiters as $recruiter) {
                        $recipient = User::find($recruiter->id);
                        if ($recipient && Gate::forUser($recipient)->allows('viewApplications', $job)) {
                            $delivery->database($recipient, new RecruiterApplicationReceived($company->id, $job->id), $application->id);
                        }
                    }
                }, 'users.id', 'id');
            }
        }

        if ($candidateAllowed) {
            $delivery->confirmationMail($application, $candidate);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Application notification job exhausted its attempts.');
    }
}
