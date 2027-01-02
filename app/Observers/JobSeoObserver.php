<?php

namespace App\Observers;

use App\Jobs\SyncGoogleJobIndex;
use App\Models\Job;

final class JobSeoObserver
{
    public function saved(Job $job): void
    {
        if ($job->wasRecentlyCreated || $job->wasChanged([
            'status', 'published_at', 'closed_at', 'expires_at', 'moderation_blocked_at',
            'title', 'description', 'company_id', 'employer_id', 'location_id', 'work_arrangement',
        ])) {
            $this->schedule($job);
        }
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
        if (config('seo.indexing_enabled') && app(\App\Services\Seo\PublicSeo::class)->active()
            && ($job->published_at || $job->getOriginal('published_at'))) {
            SyncGoogleJobIndex::dispatch((int) $job->id)->afterCommit();
        }
    }
}
