<?php
namespace App\Payments\Actions;

use App\Models\{Company, Job, PaymentOrder};
use App\Payments\DTO\{PaymentSnapshot, WebhookEvent};
use Illuminate\Support\Facades\DB;

final class ApplyPayment
{
    // Only called with a server-fetched, authenticated provider snapshot.
    // Processor-state -> company -> job -> order lock ordering serializes purchases and reversal alerts.
    public function execute(string $gateway, PaymentSnapshot $snapshot, ?WebhookEvent $event = null, ?string $hash = null, ?string $expectedOrder = null): void
    {
        $order = PaymentOrder::whereKey($snapshot->reference)->where('gateway', $gateway)->first();
        abort_unless($order && (!$expectedOrder || $order->id === $expectedOrder), 404);
        DB::transaction(function () use ($order, $gateway, $snapshot, $event, $hash) {
            $key = $snapshot->paid && filled($snapshot->transactionId) ? PaymentTransactionState::key($gateway, $snapshot->transactionId) : null;
            $state = $key ? PaymentTransactionState::lock($key) : null;
            Company::query()->lockForUpdate()->findOrFail($order->company_id);
            $job = Job::withTrashed()->where('company_id', $order->company_id)->lockForUpdate()->findOrFail($order->job_id);
            $order = PaymentOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($event) {
                $previous = DB::table('payment_receipts')->where(['gateway' => $gateway, 'event_id' => $event->id])->first();
                if ($previous) {
                    abort_unless(hash_equals($previous->body_hash, $hash) && $previous->order_id === $order->id, 409);
                    return;
                }
            }
            abort_unless((!$order->external_id || $order->external_id === $snapshot->externalId)
                && $snapshot->amount === $order->amount && $snapshot->currency === $order->currency, 409);
            if ($snapshot->paid) {
                abort_unless(filled($snapshot->transactionId), 409);
                if ($state?->review_required) {
                    abort_unless(!$order->transaction_id || $order->transaction_id === $snapshot->transactionId, 409);
                    $order->forceFill(['external_id' => $snapshot->externalId, 'transaction_id' => $snapshot->transactionId,
                        'processor_transaction_key' => $key, 'status' => $order->paid_at ? 'paid' : 'review',
                        'review_required' => true, 'last_error' => 'refund_or_dispute_review', 'reconcile_after' => null])->saveOrFail();
                } elseif ($order->paid_at) {
                    abort_unless($order->transaction_id === $snapshot->transactionId, 409);
                } else {
                    $start = $job->featured_until?->gt(now()) ? $job->featured_until : now()->toImmutable();
                    $end = $start->addDays($order->days);
                    // Unique order grant and unique gateway transaction are independent invariants.
                    DB::table('payment_grants')->insert(['order_id' => $order->id, 'job_id' => $job->id,
                        'starts_at' => $start, 'ends_at' => $end, 'created_at' => now()]);
                    $job->forceFill(['featured_until' => $end])->saveOrFail();
                    $order->forceFill(['external_id' => $snapshot->externalId, 'transaction_id' => $snapshot->transactionId,
                        'processor_transaction_key' => $key,
                        'status' => 'paid', 'paid_at' => now(), 'reconcile_after' => null, 'last_error' => null])->saveOrFail();
                }
            } elseif (!$order->paid_at && !$order->review_required) {
                $attempt = $order->reconcile_attempts + 1;
                $order->forceFill(['external_id' => $snapshot->externalId,
                    'status' => $snapshot->terminal ? 'expired' : 'pending', 'reconcile_attempts' => $attempt,
                    'reconcile_after' => $snapshot->terminal || $attempt >= 20 ? null : now()->addMinutes(min(60, 2 ** min($attempt, 6))),
                    'last_error' => $attempt >= 20 && !$snapshot->terminal ? 'manual_reconciliation' : null])->saveOrFail();
            }
            if ($event) DB::table('payment_receipts')->insert(['gateway' => $gateway, 'event_id' => $event->id,
                'body_hash' => $hash, 'order_id' => $order->id, 'processed_at' => now()]);
        }, 3);
    }
}
