<?php

namespace App\Console\Commands;

use App\Models\AIEngineRequest;
use Illuminate\Console\Command;

final class MaintainAIEngineRequests extends Command
{
    protected $signature='ai:maintain {--days=7}';
    protected $description='Expire stalled AI drafts and remove old encrypted request artifacts';
    public function handle(): int {
        $days=max(1,min(30,(int)$this->option('days')));
        // Do not replay unknown provider operations. Worker timeout is 60 seconds;
        // after 30 minutes no result should still be in progress.
        $stalled=AIEngineRequest::query()->whereIn('status',['queued','running'])
            ->where('updated_at','<',now()->subMinutes(30))
            ->update(['status'=>'failed','payload'=>null,'result'=>null,'updated_at'=>now()]);
        $deleted=AIEngineRequest::query()->whereIn('status',['succeeded','failed'])
            ->where('updated_at','<',now()->subDays($days))->delete();
        $this->info("Expired {$stalled}; removed {$deleted} old requests.");
        return self::SUCCESS;
    }
}
