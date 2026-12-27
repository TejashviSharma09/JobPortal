<?php

namespace App\Console\Commands;

use App\Jobs\SyncPublicJobIndex;
use App\Models\Job;
use Illuminate\Console\Command;

final class ReindexPublicJobs extends Command
{
    protected $signature = 'search:reindex-public-jobs';
    protected $description = 'Reconcile public job documents asynchronously, including expired/archived IDs';

    public function handle(): int
    {
        if (config('scout.driver') !== 'meilisearch') {
            $this->info('No external index is configured.');
            return self::SUCCESS;
        }
        Job::withTrashed()->select('id')->chunkById(200, function ($jobs) {
            foreach ($jobs as $job) {
                SyncPublicJobIndex::dispatch((int) $job->id);
            }
        });
        return self::SUCCESS;
    }
}
