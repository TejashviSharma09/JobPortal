<?php

namespace App\Services;

use App\Enums\InterviewStatus;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\User;
use RuntimeException;

final class InterviewRecords
{
    // Caller locks the application (and job); all interview mutations use this order.
    public static function cancelActive(JobApplication $application, User $actor, string $reason): void
    {
        foreach ($application->interviews()->scheduled()->lockForUpdate()->get() as $interview) {
            self::cancel($interview, $actor, $reason);
        }
    }

    public static function cancel(Interview $interview, User $actor, string $reason): void
    {
        self::write($interview, $actor, 'cancelled', [
            'status' => InterviewStatus::Cancelled, 'cancelled_at' => now(),
            'cancellation_reason' => $reason,
        ]);
    }

    public static function write(Interview $interview, User $actor, string $action, array $attributes): void
    {
        $interview->forceFill($attributes + [
            'updated_by' => $actor->id,
            'revision' => $interview->exists ? $interview->revision + 1 : 1,
        ]);
        if (!$interview->saveOrFail()) {
            throw new RuntimeException('Unable to save interview.');
        }
        $history = $interview->histories()->make();
        $history->forceFill([
            'actor_id' => $actor->id, 'action' => $action, 'revision' => $interview->revision,
            'starts_at' => $interview->starts_at, 'ends_at' => $interview->ends_at,
            'timezone' => $interview->timezone, 'occurred_at' => now(),
        ]);
        if (!$history->saveOrFail()) {
            throw new RuntimeException('Unable to record interview history.');
        }
        \App\Services\Integrations\InterviewCalendarSync::changed($interview);
    }
}
