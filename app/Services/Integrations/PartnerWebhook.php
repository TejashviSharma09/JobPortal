<?php

namespace App\Services\Integrations;

use App\Events\JobClosed;
use App\Events\JobExpired;
use App\Events\JobModerationChanged;
use App\Events\JobPublished;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class PartnerWebhook
{
    public static function settings(): array
    {
        return config('recruitment_integrations.partner');
    }

    public static function destination(array $settings): bool
    {
        $url = $settings['url'] ?? null;
        $parts = is_string($url) ? parse_url($url) : false;
        return $settings['enabled'] && (int) $settings['company_id'] > 0
            && is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && isset($parts['host']) && str_contains($parts['host'], '.')
            && !filter_var($parts['host'], FILTER_VALIDATE_IP)
            && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['fragment']) && !isset($parts['query'])
            && (!isset($parts['port']) || $parts['port'] === 443)
            && is_string($settings['outgoing_secret']) && strlen($settings['outgoing_secret']) >= 32
            && is_string($settings['incoming_secret']) && strlen($settings['incoming_secret']) >= 32
            && !hash_equals($settings['outgoing_secret'], $settings['incoming_secret']);
    }

    public static function signature(string $secret, string $timestamp, string $body): string
    {
        return 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    // Invoked inside the same transaction as existing committed events.
    public function record(object $event): void
    {
        $type = match (true) {
            $event instanceof JobPublished => 'job.published',
            $event instanceof JobClosed => 'job.closed',
            $event instanceof JobExpired => 'job.expired',
            $event instanceof JobModerationChanged => 'job.changed',
            default => null,
        };
        $settings = self::settings();
        if (!$type || !$settings['enabled'] || (int) $settings['company_id'] !== $event->companyId) {
            return;
        }
        if (!self::destination($settings)) {
            throw new LogicException('Configured recruitment webhook is invalid.');
        }
        $id = (string) Str::uuid();
        $body = json_encode(['event_id' => $id, 'type' => $type, 'occurred_at' => now()->toISOString(),
            'data' => ['company_id' => $event->companyId, 'job_id' => $event->jobId]], JSON_THROW_ON_ERROR);
        DB::table('partner_webhook_deliveries')->insert([
            'id' => $id, 'company_id' => $event->companyId, 'event_type' => $type,
            'destination_hash' => hash('sha256', $settings['url']), 'body' => $body,
            'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
