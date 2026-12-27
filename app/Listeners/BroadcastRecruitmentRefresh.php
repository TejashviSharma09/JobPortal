<?php

namespace App\Listeners;

use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationSubmitted;
use App\Events\CommittedEvents;
use App\Events\JobClosed;
use App\Events\JobExpired;
use App\Events\JobPublished;
use App\Events\JobModerationChanged;
use App\Events\RealtimeRefresh;
use App\Models\Job;
use App\Models\JobApplication;
use Throwable;

class BroadcastRecruitmentRefresh
{
    public function handle(ApplicationStatusChanged|ApplicationSubmitted|JobPublished|JobClosed|JobExpired|JobModerationChanged $event): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }
        try {
            if ($event instanceof JobPublished || $event instanceof JobClosed || $event instanceof JobExpired || $event instanceof JobModerationChanged) {
                event(new RealtimeRefresh('catalogue'));
                if ($event instanceof JobModerationChanged && $event->companyId
                    && Job::withTrashed()->tenantResolved()->whereKey($event->jobId)
                        ->where('company_id', $event->companyId)->exists()) {
                    event(new RealtimeRefresh('recruitment', $event->companyId));
                }
                return;
            }
            $application = JobApplication::whereKey($event->applicationId)->where('job_id', $event->jobId)->first();
            if (!$application || !$application->statusHistory()->whereKey($event->historyId)->exists()) {
                return;
            }
            event(new RealtimeRefresh('applications', (int) $application->user_id));
            if ($event->companyId && Job::withTrashed()->tenantResolved()->whereKey($event->jobId)
                ->where('company_id', $event->companyId)->exists()) {
                event(new RealtimeRefresh('recruitment', $event->companyId));
            }
        } catch (Throwable $exception) {
            CommittedEvents::recordFailure($event, $exception);
        }
    }
}
