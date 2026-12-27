<?php

namespace App\Listeners;

use App\Events\CommittedEvents;
use App\Events\CompanyInvitationCreated;
use App\Jobs\SendCompanyInvitation;
use Throwable;

class NotifyCompanyInvitationCreated
{
    public function handle(CompanyInvitationCreated $event): void
    {
        try {
            SendCompanyInvitation::dispatch($event->invitationId)->onQueue('notifications')->afterCommit();
        } catch (Throwable $exception) {
            CommittedEvents::recordFailure($event, $exception);
        }
    }
}
