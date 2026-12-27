<?php

namespace App\Services;

use Closure;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class RecruitmentCache
{
    private const PREFIX = 'recruitment:v1:';
    private const GENERATION_TTL = 86400;
    private array $metrics = ['hits' => 0, 'misses' => 0, 'fallbacks' => 0];

    public function enabled(): bool
    {
        // Never share values read from an uncommitted database transaction.
        return config('recruitment_cache.enabled') && DB::transactionLevel() === 0;
    }

    public function stats(): array
    {
        return $this->metrics;
    }

    public function remember(string $scope, int $ttl, Closure $load): array
    {
        if (!$this->enabled()) {
            return $load();
        }

        $lock = null;
        $acquired = false;
        $key = null;
        $tagged = null;
        $value = null;
        try {
            $store = $this->store();
            $namespace = self::PREFIX.$scope;
            $generation = $store->get($namespace.':generation');
            if (!is_string($generation)) {
                $store->add($namespace.':generation', (string) Str::uuid(), self::GENERATION_TTL);
                $generation = $store->get($namespace.':generation');
            }
            if (!is_string($generation)) {
                throw new RuntimeException('Cache generation unavailable.');
            }

            // Data is locale-independent: IDs and numeric counts, never rendered text.
            $key = $namespace.':'.$generation;
            $tagged = $store->tags([$namespace]);
            $value = $tagged->get($key);
            if (is_array($value)) {
                $this->metrics['hits']++;

                return $value;
            }

            $this->metrics['misses']++;
            // Bounded wait and lease. RedisStore uses the separate queue_locks connection.
            $lock = $store->lock($key.':fill', 15);
            $acquired = $lock->block(1);
            if (!$acquired) {
                throw new LockTimeoutException;
            }
            $value = $tagged->get($key);
            if (is_array($value)) {
                $this->metrics['hits']++;
                $this->metrics['misses']--;

                return $value;
            }
        } catch (LockTimeoutException) {
            $this->metrics['fallbacks']++;
        } catch (Throwable $exception) {
            $this->metrics['fallbacks']++;
            $this->warn($exception);
            // If the second cache read failed, do not attempt a cache write.
            $tagged = null;
        } finally {
            // A hit or failed read after obtaining the lock must release ownership.
            if ($acquired && (is_array($value) || $tagged === null)) {
                $this->release($lock);
                $acquired = false;
            }
        }

        try {
            // SQL errors propagate unchanged, and the loader runs only once.
            $value = $load();
            if ($acquired && $tagged !== null) {
                try {
                    if (!$tagged->put($key, $value, $ttl)) {
                        throw new RuntimeException('Cache write failed.');
                    }
                } catch (Throwable $exception) {
                    $this->warn($exception);
                }
            }

            return $value;
        } finally {
            if ($acquired) {
                $this->release($lock);
            }
        }
    }

    public function invalidate(string $scope): void
    {
        if (!config('recruitment_cache.enabled')) {
            return;
        }
        try {
            $store = $this->store();
            $namespace = self::PREFIX.$scope;
            // Rotate first: an in-flight fill of the prior generation is unreachable
            // by future readers even if it finishes after this invalidation.
            if (!$store->put($namespace.':generation', (string) Str::uuid(), self::GENERATION_TTL)) {
                throw new RuntimeException('Cache generation update failed.');
            }
            $store->tags([$namespace])->flush();
        } catch (Throwable $exception) {
            $this->warn($exception);
        }
    }

    private function store(): Repository
    {
        $store = Cache::store(config('recruitment_cache.store'));
        if (!$store->supportsTags()) {
            throw new RuntimeException('Recruitment cache requires tag support.');
        }

        return $store;
    }

    private function release($lock): void
    {
        try {
            // Owner-checked release, never forceRelease: the lease may have expired.
            $lock->release();
        } catch (Throwable $exception) {
            $this->warn($exception);
        }
    }

    private function warn(Throwable $exception): void
    {
        try {
            Log::warning('Recruitment cache unavailable', ['exception_type' => $exception::class]);
        } catch (Throwable) {
            // Cache/logging outages must not prevent authoritative SQL reads.
        }
    }
}
