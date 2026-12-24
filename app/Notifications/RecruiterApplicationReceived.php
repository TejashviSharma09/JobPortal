<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class RecruiterApplicationReceived extends Notification
{
    public function __construct(public readonly int $companyId, public readonly int $jobId)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        // Do not persist candidate name, contact details, salary, or CV data.
        return [
            'company_id' => $this->companyId,
            'job_id' => $this->jobId,
            'message' => 'A new application was received.',
        ];
    }
}
