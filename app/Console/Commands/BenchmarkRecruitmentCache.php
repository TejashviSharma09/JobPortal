<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use App\Services\PublicJobCatalogue;
use App\Services\RecruitmentCache;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BenchmarkRecruitmentCache extends Command
{
    protected $signature = 'jobs:benchmark-cache
        {--actor-id= : Verified recruiter user ID}
        {--company-id= : Authorized company ID}
        {--iterations=30 : Repetitions per workload (2-200)}';

    protected $description = 'Compare actual live and warm cached recruitment queries in development';

    public function handle(RecruitmentCache $cache, PublicJobCatalogue $catalogue, CompanyRecruitmentQueries $queries): int
    {
        if (!$this->laravel->environment(['local', 'testing'])) {
            $this->error('Run on a disposable development database, not production.');

            return self::FAILURE;
        }
        $iterations = filter_var($this->option('iterations'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 200]]);
        $actor = User::find($this->option('actor-id'));
        $company = Company::find($this->option('company-id'));
        if (!$iterations || !$actor || !$company || config('recruitment_cache.store') !== 'redis') {
            $this->error('Provide valid actor/company IDs, iteration count and the Redis cache store.');

            return self::FAILURE;
        }

        // This is the real live policy check, including active membership.
        $queries->companyCounts($actor, $company);
        $job = Job::query()->publiclyVisible()->where('company_id', $company->id)->first();
        $workloads = [
            'Public catalogue' => function () use ($catalogue) {
                $page = $catalogue->page([], 1);

                return [$page->total(), $page->pluck('id')->all()];
            },
            'Dashboard counts' => fn () => $queries->cachedCompanyCounts($actor, $company),
        ];
        if ($job) {
            $workloads['Related jobs'] = fn () => $catalogue->related($job)->pluck('id')->all();
        }

        $original = config('recruitment_cache.enabled');
        $rows = [];
        $ok = true;
        try {
            foreach ($workloads as $name => $workload) {
                config(['recruitment_cache.enabled' => false]);
                $baseline = $this->measure($workload, $iterations);
                config(['recruitment_cache.enabled' => true]);
                $workload(); // Warm outside timing.
                $before = $cache->stats()['hits'];
                $warm = $this->measure($workload, $iterations);
                $hits = $cache->stats()['hits'] - $before;
                $same = $baseline['value'] === $warm['value'];
                $ok = $ok && $same && $hits > 0;
                $rows[] = [$name, $baseline['sql'], $warm['sql'], $baseline['ms'], $warm['ms'],
                    sprintf('%d/%d (%.1f%%)', $hits, $iterations, 100 * $hits / $iterations), $same ? 'yes' : 'NO'];
            }
        } finally {
            config(['recruitment_cache.enabled' => $original]);
        }
        $this->table(['Workload', 'Live SQL/run', 'Warm SQL/run', 'Live ms/run', 'Warm ms/run', 'Cache hits', 'Same result'], $rows);
        if (!$ok) {
            $this->error('No hits or changed results: check Redis, TTL and concurrent dataset changes.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function measure(Closure $workload, int $iterations): array
    {
        DB::enableQueryLog();
        $sql = 0;
        $ns = 0;
        try {
            for ($i = 0; $i < $iterations; $i++) {
                DB::flushQueryLog();
                $start = hrtime(true);
                $value = $workload();
                $ns += hrtime(true) - $start;
                $sql += count(DB::getQueryLog());
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        return ['value' => $value, 'sql' => round($sql / $iterations, 2), 'ms' => round($ns / $iterations / 1e6, 3)];
    }
}
