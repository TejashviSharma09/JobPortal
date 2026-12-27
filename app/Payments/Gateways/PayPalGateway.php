<?php
namespace App\Payments\Gateways;

use App\Models\PaymentOrder;
use App\Payments\DTO\{Checkout, PaymentSnapshot, WebhookEvent};
use App\Payments\GatewayFailure;
use Illuminate\Http\Request;
use Illuminate\Http\Client\PendingRequest;

final class PayPalGateway extends Gateway
{
    private function base(): string { return $this->config['sandbox'] ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com'; }
    private function authorized(): PendingRequest
    {
        $token = $this->data($this->http()->withBasicAuth($this->config['client'], $this->config['secret'])
            ->asForm()->post($this->base().'/v1/oauth2/token', ['grant_type' => 'client_credentials']))['access_token'] ?? null;
        if (!is_string($token) || $token === '') throw new GatewayFailure('token_response');
        return $this->http()->withToken($token);
    }
    private function orderUrl(string $id): string { return $this->base().'/v2/checkout/orders/'.$this->id($id); }
    private function decimal(int $amount): string { return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT); }
    private function minor(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^([0-9]{1,9})\.([0-9]{2})$/D', $value, $m)) throw new GatewayFailure('provider_amount');
        return $this->amount((int) $m[1] * 100 + (int) $m[2]);
    }
    public function create(PaymentOrder $order): Checkout
    {
        $data = $this->data($this->authorized()->withHeader('PayPal-Request-Id', $order->id)->post($this->base().'/v2/checkout/orders', [
            'intent' => 'CAPTURE', 'purchase_units' => [['reference_id' => $order->id, 'custom_id' => $order->id,
                'amount' => ['currency_code' => $order->currency, 'value' => $this->decimal($order->amount)]]],
            'payment_source' => ['paypal' => ['experience_context' => ['return_url' => $this->returnUrl($order),
                'cancel_url' => $this->returnUrl($order), 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW']]],
        ]));
        $link = collect($data['links'] ?? [])->first(fn ($link) => in_array($link['rel'] ?? '', ['approve', 'payer-action'], true));
        return new Checkout($this->id($data['id'] ?? null), $this->url($link['href'] ?? null, ['www.paypal.com', 'www.sandbox.paypal.com']));
    }
    public function inspect(string $id): PaymentSnapshot
    {
        $data = $this->data($this->authorized()->get($this->orderUrl($id)));
        $units = $data['purchase_units'] ?? [];
        if (count($units) !== 1) throw new GatewayFailure('provider_units');
        $unit = $units[0]; $captures = data_get($unit, 'payments.captures', []);
        $capture = count($captures) === 1 ? $captures[0] : null;
        $amount = $this->minor(data_get($unit, 'amount.value'));
        $currency = (string) data_get($unit, 'amount.currency_code');
        $paid = ($data['status'] ?? null) === 'COMPLETED' && ($capture['status'] ?? null) === 'COMPLETED'
            && $this->minor(data_get($capture, 'amount.value')) === $amount && data_get($capture, 'amount.currency_code') === $currency;
        return new PaymentSnapshot($this->id($data['id'] ?? null), $this->id($unit['custom_id'] ?? null), $amount, $currency, $paid,
            $paid ? $this->id($capture['id'] ?? null) : null, ($data['status'] ?? '') === 'VOIDED');
    }
    public function capture(PaymentOrder $order): PaymentSnapshot
    {
        $existing = $this->inspect($order->external_id);
        if ($existing->paid || $existing->terminal) return $existing;
        if ($existing->reference !== $order->id || $existing->amount !== $order->amount || $existing->currency !== $order->currency) throw new GatewayFailure('mismatch');
        // Stable separate request ID; a lost response can safely be inspected again.
        $this->authorized()->withHeader('PayPal-Request-Id', substr(hash('sha256', 'capture:'.$order->id), 0, 36))
            ->withBody('{}', 'application/json')->post($this->orderUrl($order->external_id).'/capture');
        return $this->inspect($order->external_id);
    }
    public function webhook(Request $request): WebhookEvent
    {
        $data = $this->body($request);
        $fields = ['auth_algo' => 'PAYPAL-AUTH-ALGO', 'cert_url' => 'PAYPAL-CERT-URL', 'transmission_id' => 'PAYPAL-TRANSMISSION-ID',
            'transmission_sig' => 'PAYPAL-TRANSMISSION-SIG', 'transmission_time' => 'PAYPAL-TRANSMISSION-TIME'];
        $payload = ['webhook_id' => $this->config['webhook'], 'webhook_event' => $data];
        foreach ($fields as $key => $header) {
            $value = $request->header($header);
            abort_unless(is_string($value) && $value !== '' && strlen($value) <= 1024, 401);
            $payload[$key] = $value;
        }
        // Verification is delegated to PayPal; never fetch the supplied certificate URL ourselves.
        $result = $this->data($this->authorized()->post($this->base().'/v1/notifications/verify-webhook-signature', $payload));
        abort_unless(($result['verification_status'] ?? null) === 'SUCCESS', 401);
        $type = $data['event_type'] ?? '';
        $id = $type === 'PAYMENT.CAPTURE.COMPLETED' ? $this->id(data_get($data, 'resource.supplementary_data.related_ids.order_id')) : null;
        $review = null;
        if (in_array($type, ['PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.REVERSED'], true)) {
            $capture = data_get($data, 'resource.supplementary_data.related_ids.capture_id');
            if (!$capture && $type === 'PAYMENT.CAPTURE.REVERSED') $capture = data_get($data, 'resource.id');
            if (!$capture) {
                foreach (data_get($data, 'resource.links', []) as $link) {
                    if (($link['rel'] ?? null) === 'up' && is_string($link['href'] ?? null)
                        && preg_match('~^https://api(?:-m)?(?:\.sandbox)?\.paypal\.com/v2/payments/captures/([A-Za-z0-9_-]+)$~D', $link['href'], $match)) {
                        $capture = $match[1];
                    }
                }
            }
            if ($capture) $review = $this->id($capture);
        }
        return new WebhookEvent($this->id($data['id'] ?? null), $id, $review);
    }
}
