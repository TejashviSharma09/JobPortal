<?php

namespace App\Listeners;

use App\Events\ApplicationSubmitted;
use App\Jobs\SendApplicationConfirmation;

class NotifyApplicationSubmitted
{
    public function handle(ApplicationSubmitted $event): void
    {
        SendApplicationConfirmation::dispatch(
            $event->applicationId, $event->jobId, $event->companyId, $event->historyId,
        )->onQueue('notifications')->afterCommit();
    }
}
