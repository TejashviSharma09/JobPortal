<?php
namespace App\Payments\Gateways;

use App\Models\PaymentOrder;
use App\Payments\DTO\{Checkout, PaymentSnapshot, WebhookEvent};
use App\Payments\GatewayFailure;
use Illuminate\Http\Request;

final class StripeGateway extends Gateway
{
    private const BASE = 'https://api.stripe.com/v1/checkout/sessions';

    public function create(PaymentOrder $order): Checkout
    {
        $data = $this->data($this->http()->withToken($this->config['secret'])->asForm()
            ->withHeader('Idempotency-Key', $order->id)->post(self::BASE, [
                'mode' => 'payment', 'client_reference_id' => $order->id,
                'success_url' => $this->returnUrl($order), 'cancel_url' => $this->returnUrl($order),
                'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($order->currency),
                    'unit_amount' => $order->amount, 'product_data' => ['name' => 'JobPortal 30-day featured job']]]],
            ]));
        return new Checkout($this->id($data['id'] ?? null), $this->url($data['url'] ?? null, ['checkout.stripe.com']));
    }

    public function inspect(string $id): PaymentSnapshot
    {
        $data = $this->data($this->http()->withToken($this->config['secret'])->get(self::BASE.'/'.$this->id($id).'?expand%5B%5D=payment_intent.latest_charge'));
        $intent = $data['payment_intent'] ?? null;
        $charge = is_array($intent) ? ($intent['latest_charge'] ?? null) : null;
        $paid = ($data['payment_status'] ?? null) === 'paid' && ($data['status'] ?? null) === 'complete' && ($data['mode'] ?? null) === 'payment'
            && is_array($intent) && ($intent['status'] ?? '') === 'succeeded'
            && ($intent['amount_received'] ?? null) === ($data['amount_total'] ?? null)
            && ($intent['currency'] ?? null) === ($data['currency'] ?? null)
            && is_array($charge) && ($charge['captured'] ?? false) === true
            && ($charge['amount_refunded'] ?? null) === 0 && ($charge['disputed'] ?? true) === false;
        return new PaymentSnapshot($this->id($data['id'] ?? null), $this->id($data['client_reference_id'] ?? null),
            $this->amount($data['amount_total'] ?? null), strtoupper((string) ($data['currency'] ?? '')), $paid,
            $paid ? $this->id($intent['id'] ?? null) : null, ($data['status'] ?? '') === 'expired');
    }

    public function webhook(Request $request): WebhookEvent
    {
        $parts = explode(',', (string) $request->header('Stripe-Signature'));
        $timestamp = null; $signatures = [];
        foreach ($parts as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            if ($key === 't') $timestamp = $value;
            if ($key === 'v1') $signatures[] = $value;
        }
        abort_unless(is_string($timestamp) && ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= 300, 401);
        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $this->config['webhook']);
        abort_unless(collect($signatures)->contains(fn ($signature) => hash_equals($expected, $signature)), 401);
        $data = $this->body($request);
        $type = $data['type'] ?? '';
        $id = in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.expired', 'checkout.session.async_payment_failed'], true)
            ? $this->id(data_get($data, 'data.object.id')) : null;
        $review = in_array($type, ['charge.refunded', 'charge.dispute.created'], true)
            ? $this->id(data_get($data, 'data.object.payment_intent')) : null;
        return new WebhookEvent($this->id($data['id'] ?? null), $id, $review);
    }
}
