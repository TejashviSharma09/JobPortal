<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

final class RealtimeRefresh implements ShouldBroadcast
{
    // Existing Phase 5 default queue; payload never carries candidate/company data.
    public string $queue = 'default';

    public function __construct(private readonly string $scope, private readonly ?int $recipient = null) {}

    public function broadcastOn(): array
    {
        return match ($this->scope) {
            'catalogue' => [new Channel('catalogue')],
            'applications' => [new PrivateChannel("users.{$this->recipient}.applications")],
            'recruitment' => [new PrivateChannel("companies.{$this->recipient}.recruitment")],
            default => [],
        };
    }

    public function broadcastAs(): string
    {
        return 'recruitment.refresh';
    }

    public function broadcastWith(): array
    {
        // Socket authorization is checked at subscription, not continuously.
        // Always fetch current data over authorized HTTP; stale sockets see only an invalidation.
        return ['refresh' => true];
    }
}
