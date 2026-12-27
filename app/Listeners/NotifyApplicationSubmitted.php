<?php

namespace App\Listeners;

use App\Events\ApplicationSubmitted;
use App\Events\CommittedEvents;
use Throwable;
use App\Jobs\SendApplicationConfirmation;

class NotifyApplicationSubmitted
{
    public function handle(ApplicationSubmitted $event): void
    {
        try {
            SendApplicationConfirmation::dispatch(
                $event->applicationId, $event->jobId, $event->companyId, $event->historyId,
            )->onQueue('notifications')->afterCommit();
        } catch (Throwable $exception) {
            // A queue outage must not prevent the other post-commit listeners.
            CommittedEvents::recordFailure($event, $exception);
        }
    }
}
