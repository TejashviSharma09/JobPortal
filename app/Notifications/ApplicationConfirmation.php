<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class ApplicationConfirmation extends Notification
{
    public function __construct(public readonly int $applicationId)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'application_id' => $this->applicationId,
            'message' => 'Your application was submitted.',
        ];
    }
}
