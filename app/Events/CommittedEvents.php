<?php

namespace App\Events;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CommittedEvents
{
    public static function dispatch(object $event): void
    {
        app(\App\Services\Integrations\PartnerWebhook::class)->record($event);
        DB::afterCommit(static function () use ($event): void {
            try {
                Event::dispatch($event);
            } catch (Throwable $exception) {
                // A failed side effect cannot turn a committed write into a failed request.
                self::recordFailure($event, $exception);
            }
        });
    }

    public static function recordFailure(object $event, Throwable $exception): void
    {
        try {
            // Do not log payloads, exception messages, CV paths or recipient details.
            Log::error('Post-commit recruitment side effect failed', [
                'event' => $event::class,
                'exception_type' => $exception::class,
            ]);
        } catch (Throwable) {
            // A logging outage must not make the committed operation appear rolled back.
        }
    }
}
