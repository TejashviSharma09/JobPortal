<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Throwable;

class VerifyHorizon extends Command
{
    protected $signature = 'jobs:horizon-check';

    protected $description = 'Verify Horizon configuration before starting the local or supervised master';

    public function handle(): int
    {
        if (!extension_loaded('pcntl') || !extension_loaded('posix') || !extension_loaded('redis')) {
            $this->error('Horizon requires the CLI pcntl, posix and PhpRedis extensions.');
            return self::FAILURE;
        }
        if (config('queue.default') !== 'redis' || config('horizon.use') !== 'horizon_meta') {
            $this->error('Set QUEUE_CONNECTION=redis after draining the database queue.');
            return self::FAILURE;
        }
        if ($this->call('jobs:database-queue-status', ['--require-empty' => true]) !== self::SUCCESS
            || $this->call('jobs:redis-check') !== self::SUCCESS) {
            return self::FAILURE;
        }
        $env = $this->laravel->environment();
        $overrides = config("horizon.environments.{$env}");
        if (!is_array($overrides)) {
            $this->error('No Horizon supervisor plan for this environment.');
            return self::FAILURE;
        }
        $queues = [];
        foreach ($overrides as $name => $override) {
            $supervisor = array_replace(config("horizon.defaults.{$name}", []), $override);
            if (($supervisor['connection'] ?? null) !== 'redis'
                || ($supervisor['timeout'] ?? 0) <= 60
                || $supervisor['timeout'] >= (int) config('queue.connections.redis.retry_after')
                || ($supervisor['maxProcesses'] ?? 0) < 1) {
                $this->error('Invalid supervisor connection, timeout or process count.');
                return self::FAILURE;
            }
            $queues = array_merge($queues, $supervisor['queue'] ?? []);
        }
        sort($queues);
        if ($queues !== ['default', 'notifications', 'reports']) {
            $this->error('Each of the three recruitment queues must have exactly one supervisor.');
            return self::FAILURE;
        }

        try {
            $queue = Redis::connection('queue')->client();
            $locks = Redis::connection('queue_locks')->client();
            $horizon = Redis::connection('horizon')->client();
            $queueId = $queue->info('server')['run_id'] ?? null;
            $metadataId = $horizon->info('server')['run_id'] ?? null;
            $metadataPrefix = $horizon->getOption(\Redis::OPT_PREFIX);
            if (!$queueId || $queueId !== $metadataId
                || in_array($horizon->getDBNum(), [$queue->getDBNum(), $locks->getDBNum()], true)
                || !is_string($metadataPrefix) || $metadataPrefix === ''
                || $metadataPrefix !== config('horizon.prefix')
                || in_array($metadataPrefix, [
                    $queue->getOption(\Redis::OPT_PREFIX), $locks->getOption(\Redis::OPT_PREFIX),
                ], true)
                || !$horizon->ping()) {
                $this->error('Horizon metadata must use another DB and its own prefix on the durable queue instance.');
                return self::FAILURE;
            }
        } catch (Throwable) {
            $this->error('Unable to verify Horizon metadata connectivity.');
            return self::FAILURE;
        }

        $this->info('PASS: Horizon supervisor configuration and durable Redis metadata verified.');
        $this->warn('Check that no standalone Redis workers are running before starting Horizon.');
        return self::SUCCESS;
    }
}
