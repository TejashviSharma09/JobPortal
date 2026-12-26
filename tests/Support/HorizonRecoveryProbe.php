<?php

namespace Tests\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class HorizonRecoveryProbe implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;

    public function __construct(public readonly string $probeId) {}

    public function tags(): array
    {
        return ['development-recovery-probe'];
    }

    public function handle(): void
    {
        // Development-only job. Never deploy test classes with --no-dev.
        if (!app()->environment(['local', 'testing'])
            || getenv('JOBPORTAL_HORIZON_RECOVERY_TEST') !== '1'
            || config('queue.default') !== 'redis'
            || !\Illuminate\Support\Str::isUuid($this->probeId)) {
            throw new RuntimeException('Recovery probe is not enabled.');
        }

        $cache = Cache::store('redis');
        $key = "horizon-probe:{$this->probeId}";
        $cache->put($key.':started', ['pid' => getmypid(), 'attempt' => $this->attempts()], 600);
        if ($this->attempts() === 1) {
            // Window for manually stopping this exact local worker process.
            sleep(45);
        }
        $cache->put($key.':completed', ['attempt' => $this->attempts()], 600);
    }
}
