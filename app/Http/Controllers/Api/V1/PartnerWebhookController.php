<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Integrations\PartnerWebhook;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use JsonException;

final class PartnerWebhookController
{
    public function __invoke(Request $request)
    {
        $settings = PartnerWebhook::settings();
        abort_unless(PartnerWebhook::destination($settings), 404);
        $body = $request->getContent();
        abort_if(strlen($body) > 16384, 413);
        $timestamp = $request->header('X-JobPortal-Timestamp');
        $signature = $request->header('X-JobPortal-Signature');
        abort_unless(is_string($timestamp) && preg_match('/^[0-9]{10}$/D', $timestamp)
            && abs(now()->timestamp - (int) $timestamp) <= 300 && is_string($signature)
            && hash_equals(PartnerWebhook::signature($settings['incoming_secret'], $timestamp, $body), $signature), 401);
        try {
            $json = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }
        abort_unless(is_array($json), 400);
        $data = Validator::make($json, ['event_id' => ['required', 'uuid'], 'type' => ['required', 'in:job.acknowledged'],
            'delivery_id' => ['required', 'uuid']])->validate();
        $scope = ['company_id' => (int) $settings['company_id'], 'event_id' => strtolower($data['event_id'])];
        $hash = hash('sha256', $body);
        try {
            $replay = DB::transaction(function () use ($scope, $hash, $data, $settings) {
                $existing = DB::table('partner_webhook_receipts')->where($scope)->first();
                if ($existing) {
                    abort_unless(hash_equals($existing->body_hash, $hash), 409);
                    return true;
                }
                $delivery = DB::table('partner_webhook_deliveries')->where('id', $data['delivery_id'])
                    ->where('company_id', $scope['company_id'])->where('destination_hash', hash('sha256', $settings['url']))
                    ->where('attempts', '>', 0)->lockForUpdate()->first();
                abort_unless($delivery, 404);
                DB::table('partner_webhook_receipts')->insert($scope + ['body_hash' => $hash, 'received_at' => now()]);
                DB::table('partner_webhook_deliveries')->where('id', $delivery->id)
                    ->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
                return false;
            });
        } catch (UniqueConstraintViolationException) {
            $receipt = DB::table('partner_webhook_receipts')->where($scope)->first();
            abort_unless($receipt && hash_equals($receipt->body_hash, $hash), 409);
            $replay = true;
        }

        return response()->json(['data' => ['accepted' => true, 'duplicate' => $replay]])->header('Cache-Control', 'no-store');
    }
}
