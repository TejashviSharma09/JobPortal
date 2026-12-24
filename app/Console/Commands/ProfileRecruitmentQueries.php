<?php

namespace App\Console\Commands;

use App\Models\Job;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ProfileRecruitmentQueries extends Command
{
    protected $signature = 'jobs:profile-queries
        {--job-id= : Sample job ID}
        {--user-id= : Sample applicant ID}
        {--employer-id= : Sample employer ID}
        {--company-id= : Sample company ID}
        {--cursor-id= : Applicant ID boundary for keyset comparison}
        {--offset=10000 : Deep page offset for comparison}
        {--analyze : Execute SELECT plans using MySQL EXPLAIN ANALYZE}';

    protected $description = 'Explain representative recruitment SELECT queries on a non-production database';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Run this command against a development or staging database.');

            return self::FAILURE;
        }

        $driver = DB::getDriverName();
        $analyze = $this->option('analyze');

        if (!in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->error('Supported drivers: SQLite, MySQL and MariaDB.');

            return self::FAILURE;
        }

        if ($analyze) {
            if ($driver !== 'mysql') {
                $this->error('--analyze requires MySQL 8.0.18 or newer.');

                return self::FAILURE;
            }

            $version = (string) DB::selectOne('SELECT VERSION() AS version')->version;

            if (stripos($version, 'mariadb') !== false || version_compare($version, '8.0.18', '<')) {
                $this->error('--analyze requires MySQL 8.0.18 or newer.');

                return self::FAILURE;
            }
        }

        $ids = [
            'job-id' => DB::table('job_listings')->orderBy('id')->value('id'),
            'user-id' => DB::table('job_applications')->orderBy('id')->value('user_id'),
            'employer-id' => DB::table('employers')->orderBy('id')->value('id'),
            'company-id' => DB::table('companies')->orderBy('id')->value('id'),
        ];

        foreach ($ids as $name => $default) {
            $raw = $this->option($name) ?? $default;
            $ids[$name] = $raw === null ? null : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($ids[$name] === false) {
                $this->error("Invalid --{$name}.");

                return self::FAILURE;
            }
        }

        $offset = filter_var($this->option('offset'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        $cursorId = $this->option('cursor-id');
        if ($cursorId !== null) {
            $cursorId = filter_var($cursorId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        }
        if ($offset === false || $cursorId === false) {
            $this->error('Invalid offset or cursor ID.');

            return self::FAILURE;
        }

        $queries = [
            'Public listing' => Job::query()->publiclyVisible()->cardColumns()->latest()->orderByDesc('id')->limit(15)->toBase(),
            'Category listing' => Job::query()->publiclyVisible()->cardColumns()->filter(['category' => 'IT'])->latest()->orderByDesc('id')->limit(15)->toBase(),
        ];

        if ($ids['employer-id'] !== null) {
            $queries['Legacy employer diagnostic (compatibility)'] = Job::withTrashed()->cardColumns()
                ->where('employer_id', $ids['employer-id'])
                ->withCount('jobApplications')->latest()->orderByDesc('id')->limit(5)->toBase();
        }

        if ($ids['user-id'] !== null) {
            $queries['Candidate history'] = DB::table('job_applications')
                ->select('id', 'job_id', 'expected_salary', 'created_at')
                ->where('user_id', $ids['user-id'])->latest()->orderByDesc('id')->limit(15);
        }

        if ($ids['job-id'] !== null) {
            $applicants = DB::table('job_applications')
                ->select('id', 'job_id', 'user_id', 'expected_salary', 'cv_path', 'created_at')
                ->where('job_id', $ids['job-id'])->orderByDesc('id');
            $queries['Applicant offset page'] = (clone $applicants)->offset($offset)->limit(10);

            // Derive a boundary for the same position when possible. This is
            // diagnostic only; normal cursor pagination never scans an offset.
            $cursorId ??= (clone $applicants)->offset(max(0, $offset - 1))->value('id');
            if ($cursorId !== null && ($offset > 0 || $this->option('cursor-id') !== null)) {
                $queries['Applicant keyset page'] = (clone $applicants)->where('id', '<', $cursorId)->limit(10);
            }

            if ($ids['user-id'] !== null) {
                $queries['Application exists'] = DB::table('job_applications')
                    ->selectRaw('1')->where('job_id', $ids['job-id'])
                    ->where('user_id', $ids['user-id'])->limit(1);
            }
        }

        if ($ids['company-id'] !== null) {
            $queries['Company dashboard with counts'] = Job::withTrashed()->tenantResolved()->cardColumns()
                ->where('company_id', $ids['company-id'])->withCount('jobApplications')
                ->latest()->orderByDesc('id')->limit(5)->toBase();
            // Reporting: pre-aggregate only the selected company's applications,
            // then LEFT JOIN to retain listings with zero applications.
            $counts = DB::table('job_applications as a')
                ->join('job_listings as j', 'j.id', '=', 'a.job_id')
                ->where('j.company_id', $ids['company-id'])
                ->groupBy('a.job_id')->select('a.job_id')
                ->selectRaw('COUNT(*) AS application_count');

            $queries['Company reporting aggregate'] = DB::table('job_listings as j')
                ->leftJoinSub($counts, 'counts', fn ($join) => $join->on('j.id', '=', 'counts.job_id'))
                ->where('j.company_id', $ids['company-id'])
                ->select('j.id', 'j.title')
                ->selectRaw('COALESCE(counts.application_count, 0) AS application_count')
                ->orderByDesc('j.id')->limit(15);
        }

        $prefix = match (true) {
            $driver === 'sqlite' => 'EXPLAIN QUERY PLAN ',
            $analyze => 'EXPLAIN ANALYZE ',
            default => 'EXPLAIN ',
        };

        foreach ($queries as $label => $query) {
            $this->profile($label, $query, $prefix);
        }

        $this->info('Plans are sample-specific. Profile with representative volume and filters.');

        return self::SUCCESS;
    }

    private function profile(string $label, Builder $query, string $prefix): void
    {
        $this->newLine();
        $this->info($label);
        $this->line($query->toSql());

        foreach (DB::select($prefix.$query->toSql(), $query->getBindings()) as $row) {
            $this->line(json_encode($row, JSON_THROW_ON_ERROR));
        }
    }
}