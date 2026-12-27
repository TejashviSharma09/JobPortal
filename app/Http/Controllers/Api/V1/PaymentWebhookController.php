<?php
namespace App\Http\Controllers\Api\V1;

use App\Payments\{GatewayFailure, PaymentManager};
use App\Payments\Actions\{ApplyPayment, PaymentTransactionState};
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class PaymentWebhookController
{
    public function __invoke(string $gateway, Request $request, PaymentManager $manager, ApplyPayment $apply, PaymentTransactionState $state)
    {
        abort_if(strlen($request->getContent()) > 262144, 413);
        try {
            $driver = $manager->gateway($gateway);
            $event = $driver->webhook($request);
            $hash = hash('sha256', $request->getContent());
            $existing = DB::table('payment_receipts')->where(['gateway' => $gateway, 'event_id' => $event->id])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->body_hash, $hash), 409);
                return response()->json(['accepted' => true, 'duplicate' => true]);
            }
            if ($event->reviewTransactionId) {
                $state->flag($gateway, $event, $hash);
            } elseif ($event->externalId) {
                $snapshot = $driver->inspect($event->externalId);
                abort_unless($snapshot->externalId === $event->externalId, 409);
                $apply->execute($gateway, $snapshot, $event, $hash);
            }
            return response()->json(['accepted' => true]);
        } catch (GatewayFailure|ConnectionException) {
            // A temporary verification or lookup failure must be retried by provider.
            return response()->json(['message' => 'Payment verification unavailable.'], 503);
        } catch (UniqueConstraintViolationException) {
            $existing = DB::table('payment_receipts')->where(['gateway' => $gateway, 'event_id' => $event->id])->first();
            abort_unless($existing && hash_equals($existing->body_hash, $hash), 409);
            return response()->json(['accepted' => true, 'duplicate' => true]);
        }
    }
}
