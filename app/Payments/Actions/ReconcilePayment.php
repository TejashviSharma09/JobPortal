<?php
namespace App\Payments\Actions;

use App\Models\PaymentOrder;
use App\Payments\{GatewayFailure, PaymentManager};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

final class ReconcilePayment
{
    public function __construct(private PaymentManager $manager, private ApplyPayment $apply) {}

    public function execute(PaymentOrder $order, bool $capture = false, ?string $externalId = null): void
    {
        $lock = Cache::store(config('recruitment.coordination_store'))->lock('payment:'.$order->id, 100);
        if (!$lock->get()) return;
        try {
            $order = $order->fresh();
            if ($order->paid_at || $order->review_required) return;
            $id = $externalId ?? $order->external_id;
            if (!$id) return;
            $gateway = $this->manager->gateway($order->gateway);
            $snapshot = $capture && $order->external_id && $id === $order->external_id
                ? $gateway->capture($order) : $gateway->inspect($id);
            $this->apply->execute($order->gateway, $snapshot, expectedOrder: $order->id);
        } catch (GatewayFailure|ConnectionException) {
            $attempt = $order->reconcile_attempts + 1;
            PaymentOrder::whereKey($order->id)->whereNull('paid_at')->update(['last_error' => $attempt >= 20 ? 'manual_reconciliation' : 'provider_unavailable',
                'reconcile_attempts' => $attempt, 'reconcile_after' => $attempt >= 20 ? null : now()->addMinutes(10)]);
        } finally {
            $lock->release();
        }
    }
}
