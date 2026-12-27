<?php

namespace App\Console\Commands;

use App\Actions\JobLifecycle;
use App\Enums\JobStatus;
use App\Models\Job;
use Illuminate\Console\Command;
use Throwable;

class PublishScheduledJobs extends Command
{
    protected $signature = 'jobs:publish-due';
    protected $description = 'Publish due approved recruitment jobs';

    public function handle(JobLifecycle $lifecycle): int
    {
        $published = $failed = 0;
        Job::query()->tenantResolved()->whereNull('moderation_blocked_at')->where('status', JobStatus::Scheduled->value)
            ->whereNotNull('scheduled_publish_at')->where('scheduled_publish_at', '<=', now())
            ->select('job_listings.id')->chunkById(100, function ($jobs) use ($lifecycle, &$published, &$failed) {
                foreach ($jobs as $job) {
                    try {
                        $published += (int) $lifecycle->publishDue($job->id);
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        $this->info("Published: {$published}; failures: {$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
