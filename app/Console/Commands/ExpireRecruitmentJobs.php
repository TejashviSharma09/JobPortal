<?php

namespace App\Console\Commands;

use App\Actions\JobLifecycle;
use App\Enums\JobStatus;
use App\Models\Job;
use Illuminate\Console\Command;
use Throwable;

class ExpireRecruitmentJobs extends Command
{
    protected $signature = 'jobs:expire';
    protected $description = 'Persist effective expiry of non-archived published jobs';

    public function handle(JobLifecycle $lifecycle): int
    {
        $expired = $failed = 0;
        Job::query()->where('status', JobStatus::Published->value)
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->select('id')->chunkById(100, function ($jobs) use ($lifecycle, &$expired, &$failed) {
                foreach ($jobs as $job) {
                    try {
                        $expired += (int) $lifecycle->expire($job->id);
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        $this->info("Expired: {$expired}; failures: {$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
