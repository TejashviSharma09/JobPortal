<?php

namespace App\Console\Commands;

use App\Models\RecruitmentReport;
use App\Services\RecruitmentReportCleanup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CleanupRecruitmentReports extends Command
{
    protected $signature = 'jobs:cleanup-reports';
    protected $description = 'Expire old completed reports and safely remove their files and abandoned UUID attempts';

    public function handle(RecruitmentReportCleanup $cleanup): int
    {
        $expired = $deleted = $orphans = $failed = 0;
        RecruitmentReport::where('status', 'completed')->where('completed_at', '<=', now()->subDays(config('recruitment.report_retention_days')))
            ->select('id')->chunkById(100, function ($reports) use ($cleanup, &$expired, &$failed) {
                foreach ($reports as $report) {
                    try {
                        $expired += (int) $cleanup->expire($report->id);
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        RecruitmentReport::where('status', 'expired')->whereNotNull('path')->select('id')
            ->chunkById(100, function ($reports) use ($cleanup, &$deleted, &$failed) {
                foreach ($reports as $report) {
                    try {
                        $deleted += (int) $cleanup->deleteExpired($report->id);
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });

        try {
            // Flysystem directory listing is streamed, unlike allFiles().
            $files = Storage::disk('private')->getDriver()->listContents('reports/recruitment', true);
            foreach ($files as $file) {
                if (!$file->isFile() || $file->lastModified() === null
                    || $file->lastModified() > now()->subHours(config('recruitment.orphan_report_grace_hours'))->timestamp) {
                    continue;
                }
                try {
                    $orphans += (int) $cleanup->deleteOrphan($file->path());
                } catch (Throwable) {
                    $failed++;
                }
            }
        } catch (Throwable) {
            $failed++;
        }

        $this->info("Expired: {$expired}; report paths cleared: {$deleted}; orphans removed: {$orphans}; failures: {$failed}");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
