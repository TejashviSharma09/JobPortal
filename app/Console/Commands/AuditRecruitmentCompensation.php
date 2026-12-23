<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditRecruitmentCompensation extends Command
{
    protected $signature = 'jobs:audit-compensation {--batch=1000}';
    protected $description = 'Stream legacy and structured compensation metadata without modifying data';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Run the audit on a development or staging database.');

            return self::FAILURE;
        }

        $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);

        if ($batch === false) {
            $this->error('Batch size must be between 1 and 10000.');

            return self::FAILURE;
        }

        $stats = ['legacy_only' => 0, 'structured' => 0, 'needs_review' => 0];
        $ids = [];

        // Query Builder avoids Eloquent hydration and enum casts on old data.
        DB::table('job_listings')
            ->select('id', 'salary_min', 'salary_max', 'currency', 'salary_period')
            ->lazyById($batch)
            ->each(function (object $job) use (&$stats, &$ids) {
                if ($job->salary_min === null && $job->salary_max === null
                    && $job->currency === null && $job->salary_period === null) {
                    $stats['legacy_only']++;

                    return;
                }

                $valid = $job->salary_min !== null && $job->salary_max !== null
                    && $job->salary_min >= 0 && $job->salary_max >= $job->salary_min
                    && is_string($job->currency) && preg_match('/^[A-Z]{3}$/D', $job->currency) === 1
                    && in_array($job->salary_period, ['hourly', 'monthly', 'annually'], true);

                $stats[$valid ? 'structured' : 'needs_review']++;
                if (!$valid && count($ids) < 20) {
                    $ids[] = $job->id;
                }
            });

        $this->table(['Classification', 'Rows'], collect($stats)->map(fn ($count, $label) => [$label, $count])->values()->all());
        $this->line('First flagged IDs: '.implode(', ', $ids));
        $this->line('Format checks only; no currency conversion or data changes.');

        return self::SUCCESS;
    }
}