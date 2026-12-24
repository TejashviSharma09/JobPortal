<?php

namespace App\Listeners;

use App\Events\ApplicationSubmitted;
use App\Events\CommittedEvents;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationConfirmation;
use App\Notifications\RecruiterApplicationReceived;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Throwable;

class NotifyApplicationSubmitted
{
    public function handle(ApplicationSubmitted $event): void
    {
        // Reload authoritative data rather than carrying Eloquent models in events.
        $application = JobApplication::query()->whereKey($event->applicationId)
            ->where('job_id', $event->jobId)->first();
        if (!$application) {
            return;
        }

        $candidate = $application->user()->first();
        if ($candidate && Gate::forUser($candidate)->allows('viewHistory', $application)) {
            $this->deliver($candidate, new ApplicationConfirmation($application->id), $event);
        }

        // Fail closed for unresolved or changed company mappings.
        if ($event->companyId === null) {
            return;
        }
        $job = Job::withTrashed()->tenantResolved()->whereKey($event->jobId)
            ->where('company_id', $event->companyId)->first();
        $company = $job?->company()->first();
        if (!$company) {
            return;
        }

        $company->activeRecruiters()->chunkById(100, function ($recruiters) use ($job, $company, $event) {
            foreach ($recruiters as $recruiter) {
                if (Gate::forUser($recruiter)->allows('viewApplications', $job)) {
                    $this->deliver($recruiter, new RecruiterApplicationReceived($company->id, $job->id), $event);
                }
            }
        }, 'users.id', 'id');
    }

    private function deliver(User $recipient, Notification $notification, ApplicationSubmitted $event): void
    {
        try {
            $recipient->notify($notification);
        } catch (Throwable $exception) {
            // One failed notification must not prevent remaining recipients.
            CommittedEvents::recordFailure($event, $exception);
        }
    }
}
