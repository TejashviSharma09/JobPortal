<?php

namespace App\Jobs;

use App\Services\RecruitmentNotificationDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendCompanyInvitation implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;

    public function __construct(public readonly int $invitationId) {}

    public function tags(): array
    {
        return ['recruitment', 'notifications', 'company-invitation'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function handle(RecruitmentNotificationDelivery $delivery): void
    {
        try {
            $delivery->companyInvitationMail($this->invitationId);
        } catch (Throwable) {
            throw new RuntimeException('Company invitation notification failed.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Company invitation notification exhausted its attempts.');
    }
}
