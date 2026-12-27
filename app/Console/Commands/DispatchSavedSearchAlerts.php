<?php

namespace App\Console\Commands;

use App\Jobs\SendSavedSearchAlert;
use App\Models\SavedSearch;
use Illuminate\Console\Command;
use Throwable;

class DispatchSavedSearchAlerts extends Command
{
    protected $signature = 'search:dispatch-alerts';
    protected $description = 'Queue due alerts for opted-in saved searches';

    public function handle(): int
    {
        $failed = 0;
        SavedSearch::where('alerts_enabled', true)->where('next_alert_at', '<=', now())
            ->whereHas('user', fn ($user) => $user->whereNotNull('email_verified_at'))
            ->select(['id', 'revision', 'next_alert_at'])->chunkById(100, function ($searches) use (&$failed) {
                foreach ($searches as $search) {
                    try {
                        SendSavedSearchAlert::dispatch($search->id, $search->revision, $search->next_alert_at->format('Y-m-d H:i:s'))
                            ->onQueue('notifications')->afterCommit();
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        $this->info("Dispatch failures: {$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
