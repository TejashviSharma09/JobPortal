<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class DailyRecruitmentDigest extends Notification
{
    public function __construct(public readonly int $companyId, public readonly string $day, public readonly int $newApplications) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['company_id' => $this->companyId, 'day' => $this->day,
            'new_applications' => $this->newApplications];
    }
}
