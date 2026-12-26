<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

class VerifyRedis extends Command
{
    protected $signature = 'jobs:redis-check';

    protected $description = 'Verify local Redis connectivity, instance separation, queue safety and cache locks';

    public function handle(): int
    {
        if (config('database.redis.client') !== 'phpredis' || !extension_loaded('redis')) {
            $this->error('Install/enable the PhpRedis extension for the PHP CLI (and PHP-FPM).');
            return self::FAILURE;
        }
        if (config('queue.connections.redis.connection') !== 'queue'
            || config('cache.stores.redis.connection') !== 'cache'
            || config('cache.stores.redis.lock_connection') !== 'queue_locks') {
            $this->error('Unexpected queue/cache/lock connection mapping.');
            return self::FAILURE;
        }
        $block = (int) config('queue.connections.redis.block_for');
        $retry = (int) config('queue.connections.redis.retry_after');
        if ($block < 1 || $block >= (float) config('database.redis.queue.read_timeout') || $retry <= 120) {
            $this->error('Unsafe blocking/read timeout or retry_after (must exceed 120s).');
            return self::FAILURE;
        }

        $key = 'verify:'.Str::uuid();
        $cache = null;
        $lock = null;
        try {
            $queue = Redis::connection('queue')->client();
            $values = Redis::connection('cache')->client();
            $locks = Redis::connection('queue_locks')->client();
            foreach ([$queue, $values, $locks] as $client) {
                if (!$client->ping()) {
                    throw new \RuntimeException('Ping failed.');
                }
            }

            // INFO/CONFIG require appropriate ACL access. If unavailable this
            // diagnostic deliberately cannot certify the isolation/eviction policy.
            $queueInfo = $queue->info('server');
            $cacheInfo = $values->info('server');
            $lockInfo = $locks->info('server');
            $runId = $queueInfo['run_id'] ?? null;
            $cacheId = $cacheInfo['run_id'] ?? null;
            if (!$runId || !$cacheId || $runId === $cacheId || $runId !== ($lockInfo['run_id'] ?? null)
                || $queue->getDBNum() === $locks->getDBNum()) {
                $this->error('Queue and cache must use separate instances; locks use a separate queue-server DB.');
                return self::FAILURE;
            }
            $prefixes = array_map(fn ($client) => $client->getOption(\Redis::OPT_PREFIX), [$queue, $values, $locks]);
            if (count(array_filter($prefixes, fn ($prefix) => is_string($prefix) && $prefix !== '')) !== 3
                || count(array_unique($prefixes)) !== 3) {
                $this->error('Queue, cache and lock Redis prefixes must be different and non-empty.');
                return self::FAILURE;
            }
            $queuePolicy = $queue->config('GET', 'maxmemory-policy')['maxmemory-policy'] ?? null;
            $cachePolicy = $values->config('GET', 'maxmemory-policy')['maxmemory-policy'] ?? null;
            if ($queuePolicy !== 'noeviction') {
                $this->error('Queue/lock Redis must use noeviction.');
                return self::FAILURE;
            }
            $aof = $queue->config('GET', 'appendonly')['appendonly'] ?? null;
            if ($aof !== 'yes') {
                $this->error('Local queue Redis AOF persistence must be enabled.');
                return self::FAILURE;
            }

            $cache = Cache::store('redis');
            $cache->put($key, 'ok', 30);
            $ttl = $values->ttl((string) config('cache.prefix').$key);
            if ($cache->get($key) !== 'ok' || $ttl < 1 || $ttl > 30) {
                throw new \RuntimeException('Cache round trip failed.');
            }
            $lock = $cache->lock($key.':lock', 10);
            if (!$lock->get() || !$locks->exists((string) config('cache.prefix').$key.':lock')
                || $cache->lock($key.':lock', 10)->get()) {
                throw new \RuntimeException('Lock exclusion failed.');
            }

            $this->table(['Connection', 'Server version', 'DB', 'Eviction'], [
                ['queue', $queueInfo['redis_version'] ?? '?', $queue->getDBNum(), $queuePolicy],
                ['cache', $cacheInfo['redis_version'] ?? '?', $values->getDBNum(), $cachePolicy],
                ['queue_locks', $lockInfo['redis_version'] ?? '?', $locks->getDBNum(), $queuePolicy],
            ]);
            $this->line('Effective queue: '.config('queue.default').'; cache: '.config('cache.default'));
            $this->info('PASS: separate Redis instances, persistent non-evicting queue, TTL cache read/write and lock exclusion.');
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Redis verification failed. Check services, PHP extension, credentials, ACL and timeouts.');
            return self::FAILURE;
        } finally {
            // Only remove our own key and release our own lock. TTL is a fallback.
            try {
                $lock?->release();
                $cache?->forget($key);
            } catch (Throwable) {
                $this->warn('Probe cleanup deferred to TTL.');
            }
        }
    }
}
