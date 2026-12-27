<?php

namespace App\Jobs;

use App\Models\RecruitmentReport;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GenerateRecruitmentReport implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 5;
    public int $timeout = 60;

    public readonly string $jobToken;

    public function __construct(public readonly int $reportId)
    {
        $this->jobToken = (string) Str::uuid();
    }

    public function tags(): array
    {
        return ['recruitment', 'reports', 'generate-report'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping("report:{$this->reportId}"))->releaseAfter(15)->expireAfter(120)];
    }

    public function handle(CompanyRecruitmentQueries $queries): void
    {
        try {
            if ($this->batch()?->cancelled()) {
                RecruitmentReport::query()->whereKey($this->reportId)->whereIn('status', ['pending', 'failed'])
                    ->update(['status' => 'cancelled']);
                return;
            }
            $this->generate($queries);
        } catch (Throwable) {
            throw new RuntimeException('Recruitment report generation failed.');
        }
    }

    private function generate(CompanyRecruitmentQueries $queries): void
    {
        // A new attempt uses its own token and file. A stale attempt may never
        // publish over another attempt or a completed report.
        $token = (string) Str::uuid();
        $report = DB::transaction(function () use ($token) {
            $report = RecruitmentReport::query()->lockForUpdate()->find($this->reportId);
            if (!$report || in_array($report->status, ['completed', 'cancelled', 'expired'], true)) {
                return null;
            }
            $report->forceFill(['status' => 'processing', 'job_token' => $this->jobToken, 'run_token' => $token])->saveOrFail();
            return $report;
        });
        if (!$report) {
            return;
        }

        $owned = fn () => RecruitmentReport::query()->whereKey($this->reportId)
            ->where('job_token', $this->jobToken)->where('run_token', $token)->where('status', 'processing');
        $path = "reports/recruitment/{$this->reportId}/{$token}.csv";
        try {
            $requester = $report->requester()->first();
            $company = $report->company()->first();
            if (!$requester || !$company || !Gate::forUser($requester)->allows('view', $report)) {
                $owned()->update(['status' => 'cancelled', 'run_token' => null]);
                return;
            }

            // A bounded aggregate, not a dump of CVs, salaries or candidate data.
            $counts = $queries->companyCounts($requester, $company);
            $csv = "metric,count\n";
            $csv .= 'jobs,'.(int) $counts['jobs']."\n";
            $csv .= 'applications,'.(int) $counts['applications']."\n";
            foreach (\App\Enums\ApplicationStatus::cases() as $status) {
                $csv .= $status->value.','.(int) ($counts['statuses'][$status->value] ?? 0)."\n";
            }
            $cohort = app(\App\Services\RecruitmentAnalytics::class)->cohort($requester, $company, $report->cohort_days);
            $csv .= 'cohort_days,'.$cohort['days']."\n";
            $csv .= 'cohort_submitted,'.$cohort['submitted']."\n";
            foreach ($cohort['reached'] as $stage => $count) {
                $csv .= 'cohort_reached_'.$stage.','.$count."\n";
            }
            if (!Storage::disk('private')->put($path, $csv)) {
                throw new RuntimeException('Could not write report.');
            }

            // Recheck authorization and ownership after storage I/O.
            $fresh = RecruitmentReport::find($this->reportId);
            $requester = $fresh?->requester()->first();
            if (!$fresh || !$requester || !Gate::forUser($requester)->allows('view', $fresh)) {
                $owned()->update(['status' => 'cancelled', 'run_token' => null]);
                $this->removeUnpublished($path);
                return;
            }

            if ($owned()->update([
                'status' => 'completed', 'path' => $path, 'run_token' => null, 'completed_at' => now(),
            ]) !== 1) {
                $this->removeUnpublished($path);
            }
        } catch (Throwable) {
            // A database failure could have happened after publishing the path.
            // Never delete a possibly committed report; the cleanup task handles
            // abandoned per-attempt files when the DB outcome cannot be verified.
            $this->removeUnpublished($path);
            $owned()->update(['status' => 'pending', 'run_token' => null]);
            throw new RuntimeException('Recruitment report generation failed.');
        }
    }

    private function removeUnpublished(string $path): void
    {
        try {
            if (!RecruitmentReport::query()->useWritePdo()->where('path', $path)->exists()) {
                Storage::disk('private')->delete($path);
            }
        } catch (Throwable) {
            Log::warning('Unpublished recruitment report cleanup pending.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        // Never overwrite terminal success/cancellation or a different job's attempt.
        RecruitmentReport::query()->whereKey($this->reportId)
            ->where(function ($query) {
                $query->where('job_token', $this->jobToken)
                    ->orWhere(fn ($pending) => $pending->whereNull('job_token')->where('status', 'pending'));
            })
            ->whereIn('status', ['pending', 'processing'])
            ->update(['status' => 'failed', 'run_token' => null]);
        Log::warning('Recruitment report job exhausted its attempts.');
    }
}
