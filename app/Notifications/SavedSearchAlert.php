<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SavedSearchAlert extends Notification
{
    public function __construct(public readonly int $searchId, public readonly int $count) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['search_id' => $this->searchId, 'count' => $this->count, 'message' => 'New jobs match a saved search.'];
    }
}
