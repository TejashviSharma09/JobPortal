<?php
namespace App\Payments;

use App\Payments\Contracts\PaymentGateway;
use App\Payments\Gateways\{StripeGateway, PayPalGateway, RazorpayGateway};
use Illuminate\Support\Facades\DB;

final class PaymentManager
{
    public function available(): array
    {
        return array_filter(config('payments.gateways'), fn ($c) => $c['enabled'] && filled($c['secret']) && filled($c['webhook'])
            && (!array_key_exists('client', $c) || filled($c['client'])) && $c['amount'] > 0 && $c['amount'] <= 100000000);
    }
    public function default(): ?string
    {
        $available = $this->available();
        $default = DB::table('payment_settings')->where('key', 'default')->value('value') ?? config('payments.default');
        return isset($available[$default]) ? $default : array_key_first($available);
    }
    public function gateway(string $name): PaymentGateway
    {
        // Existing orders still reconcile if checkout is disabled, provided credentials remain.
        $config = config('payments.gateways.'.$name);
        abort_unless(in_array($name, ['stripe','paypal','razorpay','upi_qr'], true) && is_array($config)
            && filled($config['secret']) && filled($config['webhook']) && (!array_key_exists('client', $config) || filled($config['client'])), 404);
        return match ($name) {
            'stripe' => new StripeGateway($config),
            'paypal' => new PayPalGateway($config),
            'razorpay' => new RazorpayGateway($config),
            'upi_qr' => new RazorpayGateway($config, true),
        };
    }
}
