<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Ramsey\Uuid\Uuid;

class InterviewReminder extends Notification
{
    public function __construct(public readonly int $interviewId, public readonly int $revision) {}

    public static function key(int $interviewId, int $revision, int $recipientId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "jobportal:interview:{$interviewId}:{$revision}:recipient:{$recipientId}")->toString();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        // No job title, participant identity, meeting address or feedback in payloads.
        return [
            'interview_id' => $this->interviewId, 'revision' => $this->revision,
            'message' => 'You have an upcoming interview. Open your interview page for current details.',
        ];
    }
}
