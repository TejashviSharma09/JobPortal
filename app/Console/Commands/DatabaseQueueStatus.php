<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseQueueStatus extends Command
{
    protected $signature = 'jobs:database-queue-status {--require-empty : Fail if pending or failed database jobs remain}';

    protected $description = 'Inspect the legacy database queue before changing queue backends (read only)';

    public function handle(): int
    {
        try {
            $connection = DB::connection(config('queue.connections.database.connection'));
            $table = config('queue.connections.database.table');
            $timestamp = now()->timestamp;

            $rows = $connection->table($table)
                ->select('queue')
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw('SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) AS reserved_count')
                ->selectRaw('SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END) AS delayed_count', [$timestamp])
                ->selectRaw('SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END) AS ready_count', [$timestamp])
                ->groupBy('queue')
                ->orderBy('queue')
                ->get();
            if (config('queue.failed.driver') !== 'database-uuids' && config('queue.failed.driver') !== 'database') {
                $this->error('Unable to verify failed jobs: expected a database failed-job driver.');
                return self::FAILURE;
            }
            $failed = DB::connection(config('queue.failed.database'))
                ->table(config('queue.failed.table'))->where('connection', 'database')->count();

            $this->table(
                ['Queue', 'Ready', 'Delayed', 'Reserved', 'Total'],
                $rows->map(fn ($row) => [
                    $row->queue,
                    $row->ready_count,
                    $row->delayed_count,
                    $row->reserved_count,
                    $row->total,
                ])->all()
            );
            $pending = (int) $rows->sum('total');
            $this->line("Pending database jobs: {$pending}; failed database jobs: {$failed}");
            if ($this->option('require-empty') && ($pending !== 0 || $failed !== 0)) {
                $this->error('Cutover blocked. Resolve delayed, reserved, ready and failed database jobs.');
                return self::FAILURE;
            }
            $this->info('Inspection complete. Stop producers before relying on this snapshot.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);

            $this->error(
                'Could not inspect the configured database queue or failed-job table.'
            );

            if (app()->environment('local')) {
                $this->error($e->getMessage());
            }

            return self::FAILURE;
        }
    }
}
