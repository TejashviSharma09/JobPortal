<?php

namespace App\Console\Commands;

use App\Jobs\SyncInterviewCalendar;
use App\Services\Integrations\GoogleCalendarClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DispatchCalendarSync extends Command
{
    protected $signature = 'calendar:dispatch';
    protected $description = 'Queue due opted-in interview calendar synchronizations';

    public function handle(): int
    {
        if (GoogleCalendarClient::enabled()) {
            DB::table('interview_calendar_syncs')->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')
                ->limit(100)->pluck('interview_id')->each(fn ($id) => SyncInterviewCalendar::dispatch((int) $id));
        }
        return self::SUCCESS;
    }
}
