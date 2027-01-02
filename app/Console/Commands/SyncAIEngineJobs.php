<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\AI\AIEngineClient;
use App\Services\AI\PublicJobDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class SyncAIEngineJobs extends Command
{
    protected $signature='ai:sync-jobs {--id= : Reconcile one job} {--limit=1000 : Max jobs per manual run}';
    protected $description='Synchronize current published jobs; never index private drafts';
    public function handle(AIEngineClient $client): int {
        if (!config('ai_engine.enabled') || !config('ai_engine.vectors')) return self::FAILURE;
        $lock=Cache::lock('ai-engine-index-jobs',3600);
        if (!$lock->get()) return self::FAILURE;
        try {
            $query=Job::withTrashed()->select('id')->orderBy('id');
            if ($this->option('id')) $query->whereKey($this->option('id'));
            $ids=$this->option('id') ? [(int)$this->option('id')] : $query->limit(max(1,min(10000,(int)$this->option('limit'))))->pluck('id');
            foreach ($ids as $id) {
                $job=Job::query()->publiclyVisible()->find($id);
                $payload=$job?PublicJobDocument::from($job):['kind'=>'job','source_id'=>(string)$id];
                $client->call('/v1/vectors/'.($job?'upsert':'delete'),'public','indexer','vector:write',$payload,(string)Str::uuid());
            }
            $this->info('Index reconciliation finished.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Index reconciliation stopped; retry after checking service health.');
            return self::FAILURE;
        } finally { $lock->release(); }
    }
}
