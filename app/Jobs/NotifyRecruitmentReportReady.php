<?php

namespace App\Jobs;

use App\Models\RecruitmentReport;
use App\Notifications\RecruitmentReportReady;
use App\Services\RecruitmentNotificationDelivery;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class NotifyRecruitmentReportReady implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 5;
    public int $timeout = 60;

    public function __construct(public readonly int $reportId) {}

    public function tags(): array
    {
        return ['recruitment', 'reports', 'report-ready'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function handle(RecruitmentNotificationDelivery $delivery): void
    {
        try {
            if ($this->batch()?->cancelled()) {
                return;
            }
            $report = RecruitmentReport::find($this->reportId);
            $recipient = $report?->requester()->first();
            if (!$report || $report->status !== 'completed' || !$recipient
                || !Gate::forUser($recipient)->allows('view', $report)) {
                return;
            }

            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "jobportal:report-ready:{$report->id}:{$recipient->id}")->toString();
            $delivery->databaseWithKey($recipient, new RecruitmentReportReady($report->id, $report->company_id), $key);
        } catch (Throwable) {
            throw new RuntimeException('Recruitment report notification failed.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Recruitment report notification exhausted its attempts.');
    }
}
