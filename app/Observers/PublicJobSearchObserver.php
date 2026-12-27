<?php

namespace App\Observers;

use App\Jobs\SyncPublicJobIndex;
use App\Models\Job;

final class PublicJobSearchObserver
{
    public function saved(Job $job): void
    {
        $this->schedule($job);
    }

    public function deleted(Job $job): void
    {
        $this->schedule($job);
    }

    public function restored(Job $job): void
    {
        $this->schedule($job);
    }

    private function schedule(Job $job): void
    {
        if (config('scout.driver') === 'meilisearch') {
            SyncPublicJobIndex::dispatch((int) $job->id)->afterCommit();
        }
    }
}
