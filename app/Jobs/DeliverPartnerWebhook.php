<?php

namespace App\Jobs;

use App\Services\Integrations\PartnerWebhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

final class DeliverPartnerWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 20;
    public const MAX_ATTEMPTS = 5;

    public function __construct(public string $deliveryId) {}

    public function handle(): void
    {
        $settings = PartnerWebhook::settings();
        if (!PartnerWebhook::destination($settings)) {
            return;
        }
        $row = DB::transaction(function () use ($settings) {
            $row = DB::table('partner_webhook_deliveries')->where('id', $this->deliveryId)
                ->whereNull('delivered_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
                ->lockForUpdate()->first();
            if (!$row) return null;
            if ((int) $row->company_id !== (int) $settings['company_id']
                || !hash_equals($row->destination_hash, hash('sha256', $settings['url']))
                || $row->attempts >= self::MAX_ATTEMPTS) {
                DB::table('partner_webhook_deliveries')->where('id', $row->id)->update([
                    'failed_at' => now(), 'next_attempt_at' => null, 'last_error' => 'configuration_or_attempt_limit', 'updated_at' => now(),
                ]);
                return null;
            }
            ++$row->attempts;
            DB::table('partner_webhook_deliveries')->where('id', $row->id)->update([
                'attempts' => $row->attempts, 'next_attempt_at' => now()->addMinutes(2), 'updated_at' => now(),
            ]);
            $row->attempt_log_id = DB::table('partner_webhook_attempts')->insertGetId([
                'delivery_id' => $row->id, 'attempt' => $row->attempts, 'result' => 'started', 'created_at' => now(),
            ]);
            return $row;
        });
        if (!$row) return;

        $timestamp = (string) now()->timestamp;
        $status = null;
        try {
            $response = Http::connectTimeout(2)->timeout(8)->withoutRedirecting()
                ->withHeaders(['X-JobPortal-Timestamp' => $timestamp,
                    'X-JobPortal-Signature' => PartnerWebhook::signature($settings['outgoing_secret'], $timestamp, $row->body),
                    'X-JobPortal-Event-Id' => $row->id])
                ->withBody($row->body, 'application/json')->post($settings['url']);
            $status = $response->status();
            $ok = $response->successful();
            $retry = in_array($status, [408, 429, 500, 502, 503, 504], true);
            $error = 'http_failure';
        } catch (ConnectionException) {
            $ok = false;
            $retry = true;
            $error = 'connection_failure';
        }
        DB::transaction(function () use ($row, $status, $ok, $retry, $error) {
            $failed = !$ok && (!$retry || $row->attempts >= self::MAX_ATTEMPTS);
            DB::table('partner_webhook_deliveries')->where('id', $row->id)->where('attempts', $row->attempts)->update([
                'delivered_at' => $ok ? now() : null, 'failed_at' => $failed ? now() : null,
                'next_attempt_at' => $ok || $failed ? null : now()->addSeconds(60 * (2 ** ($row->attempts - 1))),
                'last_status' => $status, 'last_error' => $ok ? null : $error, 'updated_at' => now(),
            ]);
            DB::table('partner_webhook_attempts')->where('id', $row->attempt_log_id)->update(['status' => $status, 'result' => $ok ? 'delivered' : ($failed ? 'failed' : 'retry')]);
        });
    }
}
