<?php
namespace App\Console\Commands;

use App\Jobs\ReconcilePaymentOrder;
use App\Models\PaymentOrder;
use App\Payments\Actions\ReconcilePayment;
use Illuminate\Console\Command;

final class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--order=} {--external-id=}';
    protected $description = 'Queue due payment checks or recover a specified provider object after verifying its reference and amount';
    public function handle(ReconcilePayment $action): int
    {
        if ($id = $this->option('order')) {
            $order = PaymentOrder::findOrFail($id);
            $action->execute($order, externalId: $this->option('external-id'));
            $this->info($order->fresh()->status);
            return self::SUCCESS;
        }
        PaymentOrder::whereNull('paid_at')->where('reconcile_after', '<=', now())->orderBy('reconcile_after')
            ->limit(100)->pluck('id')->each(fn ($id) => ReconcilePaymentOrder::dispatch($id));
        return self::SUCCESS;
    }
}
