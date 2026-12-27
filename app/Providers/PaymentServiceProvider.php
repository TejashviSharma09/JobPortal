<?php
namespace App\Providers;

use App\Payments\PaymentManager;
use App\Payments\Contracts\PaymentGateway;
use Illuminate\Support\ServiceProvider;

final class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PaymentManager::class);
        // Default binding is useful for consumers with no persisted order. Payment
        // actions must resolve the explicit persisted gateway instead.
        $this->app->bind(PaymentGateway::class, fn ($app) => $app->make(PaymentManager::class)->gateway(
            $app->make(PaymentManager::class)->default() ?? abort(503)));
    }
}
