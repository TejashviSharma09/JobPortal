<?php

namespace App\Services;

use App\Models\RecruitmentReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RecruitmentReportCleanup
{
    public function expire(int $reportId): bool
    {
        return DB::transaction(function () use ($reportId) {
            $report = RecruitmentReport::query()->lockForUpdate()->find($reportId);
            if (!$report || $report->status !== 'completed' || !$report->completed_at
                || $report->completed_at->gt(now()->subDays(config('recruitment.report_retention_days')))) {
                return false;
            }
            // Persist the terminal state first. Even if storage deletion fails,
            // downloads now deny access and future runs can retry cleanup.
            $report->forceFill(['status' => 'expired'])->saveOrFail();

            return true;
        }, 3);
    }

    public function deleteExpired(int $reportId): bool
    {
        return DB::transaction(function () use ($reportId) {
            $report = RecruitmentReport::query()->lockForUpdate()->find($reportId);
            if (!$report || $report->status !== 'expired' || !$report->path) {
                return false;
            }
            $parsed = $this->parse($report->path);
            if (!$parsed || $parsed[0] !== $report->id) {
                throw new RuntimeException('Unexpected report path.');
            }

            $this->delete($report->path);
            $report->forceFill(['path' => null])->saveOrFail();

            return true;
        });
    }

    public function deleteOrphan(string $path): bool
    {
        $parsed = $this->parse($path);
        if (!$parsed) {
            return false; // Unknown filenames, directories and CVs are not touched.
        }
        [$reportId, $token] = $parsed;
        $disk = Storage::disk('private');

        return DB::transaction(function () use ($path, $reportId, $token, $disk) {
            // A writer must own this same report row and token to publish.
            $report = RecruitmentReport::query()->lockForUpdate()->find($reportId);
            if ($report && ($report->path === $path
                || ($report->status === 'processing' && $report->run_token === $token))) {
                return false;
            }
            if (RecruitmentReport::query()->useWritePdo()->where('path', $path)->exists()
                || !$disk->exists($path)
                || $disk->lastModified($path) > now()->subHours(config('recruitment.orphan_report_grace_hours'))->timestamp) {
                return false;
            }

            $this->delete($path);
            return true;
        });
    }

    private function parse(string $path): ?array
    {
        if (!preg_match('~^reports/recruitment/([1-9][0-9]*)/([0-9a-f-]{36})\.csv$~D', $path, $parts)
            || !Str::isUuid($parts[2])) {
            return null;
        }
        $id = filter_var($parts[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id ? [$id, $parts[2]] : null;
    }

    private function delete(string $path): void
    {
        $disk = Storage::disk('private');
        if ($disk->exists($path) && !$disk->delete($path)) {
            throw new RuntimeException('Report deletion failed.');
        }
    }
}
