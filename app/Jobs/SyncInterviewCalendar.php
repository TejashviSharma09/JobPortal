<?php

namespace App\Jobs;

use App\Services\Integrations\GoogleCalendarClient;
use App\Services\Integrations\InterviewCalendarSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SyncInterviewCalendar implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 70;

    public function __construct(public int $interviewId) {}

    public function handle(InterviewCalendarSync $sync, GoogleCalendarClient $client): void
    {
        $sync->run($this->interviewId, $client);
    }
}
