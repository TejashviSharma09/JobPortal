<?php

namespace App\Jobs;

use App\Services\Seo\GoogleIndexing;
use App\Services\Seo\PublicSeo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;

final class SyncGoogleJobIndex implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 30;
    public int $timeout = 60;
    public array $backoff = [60, 300, 1800];

    public function __construct(public int $jobId) {}

    public function middleware(): array
    {
        // Serialize notifications for each URL and always re-read committed state.
        return [(new WithoutOverlapping('seo:google:'.$this->jobId))->releaseAfter(30)->expireAfter(120)];
    }

    public function handle(PublicSeo $seo, GoogleIndexing $google): void
    {
        if (! config('seo.indexing_enabled') || ! $seo->active()) {
            return;
        }
        $url = $seo->url('/jobs/'.$this->jobId);
        $job = $seo->job($this->jobId);
        $schema = $job ? $seo->jobPosting($job) : null;
        if ($job && ! $schema) {
            // Google Indexing API is limited to valid JobPosting pages.
            return;
        }
        $type = $job ? 'URL_UPDATED' : 'URL_DELETED';
        $key = 'seo:indexed:'.hash('sha256', $url);
        $fingerprint = hash('sha256', json_encode([$type, $schema], JSON_THROW_ON_ERROR));
        if (Cache::get($key) === $fingerprint) {
            return;
        }
        // Reserve quota atomically on the shared coordination store. Attempts
        // including failures consume quota; wait until the next quota window.
        $store = Cache::store(config('recruitment.coordination_store'));
        $allowed = $store->lock('seo:indexing-quota-lock', 10)->block(5, function () {
            $key = 'seo:indexing-quota:'.now('UTC')->toDateString();
            $store = Cache::store(config('recruitment.coordination_store'));
            $store->add($key, 0, 172800);
            if ((int) $store->get($key) >= max(1, (int) config('seo.indexing_daily_quota'))) {
                return false;
            }
            $store->increment($key);
            return true;
        });
        if (! $allowed) {
            $this->release(3600);
            return;
        }
        $google->publish($url, $type);
        Cache::put($key, $fingerprint, now()->addDays(7));
    }
}
