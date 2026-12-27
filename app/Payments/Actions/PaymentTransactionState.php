<?php
namespace App\Payments\Actions;

use App\Models\PaymentOrder;
use App\Payments\DTO\WebhookEvent;
use Illuminate\Support\Facades\DB;

final class PaymentTransactionState
{
    public static function key(string $gateway, string $transaction): string
    {
        return hash('sha256', ($gateway === 'upi_qr' ? 'razorpay' : $gateway).':'.$transaction);
    }

    // Called inside a transaction before taking company, job or order locks.
    public static function lock(string $key): object
    {
        DB::table('payment_transaction_states')->insertOrIgnore(['processor_key' => $key, 'review_required' => false, 'updated_at' => now()]);
        return DB::table('payment_transaction_states')->where('processor_key', $key)->lockForUpdate()->first();
    }

    public function flag(string $gateway, WebhookEvent $event, string $hash): void
    {
        $key = self::key($gateway, $event->reviewTransactionId);
        DB::transaction(function () use ($key, $gateway, $event, $hash) {
            self::lock($key);
            $receipt = DB::table('payment_receipts')->where(['gateway' => $gateway, 'event_id' => $event->id])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->body_hash, $hash), 409);
                return;
            }
            DB::table('payment_transaction_states')->where('processor_key', $key)->update(['review_required' => true, 'updated_at' => now()]);
            $order = PaymentOrder::where('processor_transaction_key', $key)->lockForUpdate()->first();
            if ($order) $order->forceFill(['review_required' => true, 'last_error' => 'refund_or_dispute_review', 'reconcile_after' => null])->saveOrFail();
            DB::table('payment_receipts')->insert(['gateway' => $gateway, 'event_id' => $event->id,
                'body_hash' => $hash, 'order_id' => $order?->id, 'processed_at' => now()]);
        }, 3);
    }
}
