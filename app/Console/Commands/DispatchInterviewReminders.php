<?php

namespace App\Console\Commands;

use App\Jobs\SendInterviewReminder;
use App\Models\Interview;
use Illuminate\Console\Command;
use Throwable;

class DispatchInterviewReminders extends Command
{
    protected $signature = 'interviews:dispatch-reminders';
    protected $description = 'Queue due reminders for future scheduled interviews';

    public function handle(): int
    {
        $now = now();
        $attempted = $failed = 0;
        Interview::query()->scheduled()->whereNull('reminded_at')
            ->where('reminder_due_at', '<=', $now)->where('starts_at', '>', $now)
            ->whereHas('application', fn ($query) => $query->where('status', 'interview_scheduled')
                ->whereHas('job', fn ($job) => $job->tenantResolved()->whereNull('job_listings.deleted_at')))
            ->select(['id', 'revision'])->chunkById(100, function ($interviews) use (&$attempted, &$failed) {
                foreach ($interviews as $interview) {
                    try {
                        SendInterviewReminder::dispatch($interview->id, $interview->revision)
                            ->onQueue('notifications')->afterCommit();
                        $attempted++;
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        $this->info("Dispatch attempts: {$attempted}; failures: {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
