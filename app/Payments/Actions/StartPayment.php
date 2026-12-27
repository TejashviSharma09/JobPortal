<?php
namespace App\Payments\Actions;

use App\Models\{Company, Job, PaymentOrder, User};
use App\Payments\{PaymentManager, GatewayFailure};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Support\Str;

final class StartPayment
{
    public function __construct(private PaymentManager $manager) {}

    public function execute(User $actor, Job $job, string $gateway, string $key): PaymentOrder
    {
        $key = strtolower($key);
        $available = $this->manager->available();
        abort_unless(isset($available[$gateway]), 422);
        $settings = $available[$gateway];
        [$order, $created] = DB::transaction(function () use ($actor, $job, $gateway, $key, $settings) {
            $company = Company::query()->lockForUpdate()->findOrFail($job->company_id);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('update', $company);
            $job = Job::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($job->id);
            $existing = PaymentOrder::where('company_id', $company->id)->where('request_key', $key)->lockForUpdate()->first();
            if ($existing) {
                abort_unless((int) $existing->job_id === (int) $job->id && $existing->gateway === $gateway, 409);
                return [$existing, false];
            }
            abort_unless(Job::publiclyVisible()->whereKey($job->id)->exists(), 422);
            $order = new PaymentOrder;
            $order->forceFill(['id' => (string) Str::uuid(), 'company_id' => $company->id, 'job_id' => $job->id,
                'user_id' => $actor->id, 'request_key' => $key, 'gateway' => $gateway, 'amount' => $settings['amount'],
                'currency' => $settings['currency'], 'days' => (int) config('payments.days'), 'status' => 'creating'])->saveOrFail();
            return [$order, true];
        }, 3);
        if (!$created) return $order;

        // Never repeat an ambiguous create automatically: Razorpay does not
        // guarantee create idempotency for all methods. Webhooks/operator
        // reconciliation can recover the remote object from its reference.
        try {
            $checkout = $this->manager->gateway($gateway)->create($order);
            DB::transaction(function () use ($order, $checkout) {
                $current = PaymentOrder::lockForUpdate()->findOrFail($order->id);
                abort_unless(!$current->external_id || $current->external_id === $checkout->externalId, 409);
                $current->forceFill(['external_id' => $checkout->externalId, 'checkout_url' => $checkout->url, 'qr_url' => $checkout->qrUrl]);
                if ($current->status === 'creating') $current->forceFill(['status' => 'pending', 'reconcile_after' => now()->addMinute()]);
                $current->saveOrFail();
            }, 3);
        } catch (GatewayFailure|ConnectionException) {
            PaymentOrder::whereKey($order->id)->where('status', 'creating')->update(['status' => 'unknown', 'last_error' => 'creation_uncertain']);
        }
        return $order->fresh();
    }
}
