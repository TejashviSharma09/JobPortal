<?php

namespace App\Console\Commands;

use App\Services\CvStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcilePendingCvUploads extends Command
{
    protected $signature = 'jobs:reconcile-cvs {--apply : Remove abandoned tracked uploads}
        {--writers-paused : Confirm HTTP, workers and all other writers have stopped}';
    protected $description = 'Review or reconcile tracked application CV upload intents';

    public function handle(CvStorageService $storage): int
    {
        $count = DB::table('pending_cv_uploads')->count();
        $this->info("Pending CV uploads: {$count}");
        if (!$this->option('apply')) {
            $this->info('Dry run. Pending rows may be active; nothing removed.');
            return self::SUCCESS;
        }

        if (!$this->laravel->isDownForMaintenance() || !$this->option('writers-paused')) {
            $this->error('Apply requires maintenance mode and explicit confirmation that ALL writers are stopped.');
            return self::FAILURE;
        }

        $failed = 0;
        $processed = 0;
        DB::table('pending_cv_uploads')->orderBy('id')->chunkById(100, function ($rows) use ($storage, &$failed, &$processed) {
            foreach ($rows as $row) {
                try {
                    $storage->reconcile($row->path);
                    $processed++;
                } catch (Throwable $exception) {
                    report($exception);
                    $this->warn("Unable to reconcile pending upload ID {$row->id}; retained for review.");
                    $failed++;
                }
            }
        });
        $this->info("Processed: {$processed}; failures: {$failed}");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}