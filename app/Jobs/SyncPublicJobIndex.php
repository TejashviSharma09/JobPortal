<?php

namespace App\Jobs;

use App\Models\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

final class SyncPublicJobIndex implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 30;

    public function __construct(public int $jobId) {}

    public function backoff(): array { return [10, 30, 120, 300]; }

    public function handle(): void
    {
        if (config('scout.driver') !== 'meilisearch') {
            return;
        }
        $lock = Cache::store(config('recruitment.coordination_store'))->lock('search:job:'.$this->jobId, 60);
        if (!$lock->get()) {
            $this->release(10);
            return;
        }
        try {
            $job = Job::query()->publiclyVisible()->find($this->jobId);
            if ($job) {
                $job->searchableUsing()->update($job->newCollection([$job]));
            } else {
                // Tombstone with the exact ID, including force-deleted rows.
                $stub = new Job;
                $stub->forceFill(['id' => $this->jobId]);
                $stub->searchableUsing()->delete($stub->newCollection([$stub]));
            }
        } catch (Throwable) {
            throw new RuntimeException('Public job index synchronization failed.');
        } finally {
            $lock->release();
        }
    }
}
