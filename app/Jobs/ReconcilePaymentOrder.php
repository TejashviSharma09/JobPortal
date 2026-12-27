<?php
namespace App\Jobs;

use App\Models\PaymentOrder;
use App\Payments\Actions\ReconcilePayment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ReconcilePaymentOrder implements ShouldQueue
{
    use Queueable;
    public int $timeout = 80;
    public int $tries = 1;
    public function __construct(public string $orderId) {}
    public function handle(ReconcilePayment $action): void
    {
        $order = PaymentOrder::find($this->orderId);
        if ($order && $order->reconcile_after?->lte(now()) && !$order->paid_at) $action->execute($order);
    }
}
