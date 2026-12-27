<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class RecruitmentReportReady extends Notification
{
    public function __construct(public readonly int $reportId, public readonly int $companyId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['report_id' => $this->reportId, 'company_id' => $this->companyId,
            'message' => 'Your recruitment report is ready.'];
    }
}
