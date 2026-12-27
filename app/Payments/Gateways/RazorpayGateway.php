<?php
namespace App\Payments\Gateways;

use App\Models\PaymentOrder;
use App\Payments\DTO\{Checkout, PaymentSnapshot, WebhookEvent};
use Illuminate\Http\Request;

final class RazorpayGateway extends Gateway
{
    public function __construct(array $config, private bool $qr = false) { parent::__construct($config); }
    private function api(): \Illuminate\Http\Client\PendingRequest { return $this->http()->withBasicAuth($this->config['client'], $this->config['secret']); }
    private function path(): string { return 'https://api.razorpay.com/v1/'.($this->qr ? 'payments/qr_codes' : 'payment_links'); }
    public function create(PaymentOrder $order): Checkout
    {
        $payload = $this->qr ? [
            'type' => 'upi_qr', 'name' => 'JobPortal promotion', 'usage' => 'single_use', 'fixed_amount' => true,
            'payment_amount' => $order->amount, 'close_by' => now()->addMinutes(30)->timestamp, 'notes' => ['order_id' => $order->id],
        ] : [
            'amount' => $order->amount, 'currency' => $order->currency, 'accept_partial' => false,
            'reference_id' => $order->id, 'description' => 'JobPortal promotion', 'expire_by' => now()->addHours(2)->timestamp,
            'callback_url' => $this->returnUrl($order), 'callback_method' => 'get',
        ];
        $data = $this->data($this->api()->post($this->path(), $payload));
        return $this->qr
            ? new Checkout($this->id($data['id'] ?? null), qrUrl: $this->url($data['image_url'] ?? null, ['rzp.io', 'razorpay.com', 'cdn.razorpay.com', 'rzp.link']))
            : new Checkout($this->id($data['id'] ?? null), $this->url($data['short_url'] ?? null, ['rzp.io', 'rzp.link']));
    }
    public function inspect(string $id): PaymentSnapshot
    {
        $url = $this->path().'/'.$this->id($id);
        $data = $this->data($this->api()->get($url));
        if ($this->qr) {
            $amount = $this->amount($data['payment_amount'] ?? null);
            $items = ($data['payments_count_received'] ?? 0) > 0
                ? $this->data($this->api()->get($url.'/payments'))['items'] ?? [] : [];
            $p = count($items) === 1 ? $items[0] : null;
            $paid = ($data['usage'] ?? '') === 'single_use' && ($data['fixed_amount'] ?? false) === true
                && ($p['status'] ?? '') === 'captured' && ($p['amount_refunded'] ?? null) === 0 && ($p['amount'] ?? null) === $amount && ($p['currency'] ?? '') === 'INR';
            return new PaymentSnapshot($this->id($data['id'] ?? null), $this->id(data_get($data, 'notes.order_id')),
                $amount, 'INR', $paid, $paid ? $this->id($p['id'] ?? null) : null, ($data['status'] ?? '') === 'closed' && ($data['payments_count_received'] ?? 0) === 0);
        }
        $amount = $this->amount($data['amount'] ?? null);
        $payments = $data['payments'] ?? [];
        $p = count($payments) === 1 ? $payments[0] : null;
        $payment = ($data['status'] ?? '') === 'paid' && isset($p['payment_id'])
            ? $this->data($this->api()->get('https://api.razorpay.com/v1/payments/'.$this->id($p['payment_id']))) : null;
        $paid = ($data['status'] ?? '') === 'paid' && ($data['amount_paid'] ?? null) === $amount
            && ($payment['status'] ?? '') === 'captured' && ($payment['amount_refunded'] ?? null) === 0 && ($payment['amount'] ?? null) === $amount
            && ($payment['currency'] ?? '') === ($data['currency'] ?? null)
            && ($payment['id'] ?? '') === ($p['payment_id'] ?? null);
        return new PaymentSnapshot($this->id($data['id'] ?? null), $this->id($data['reference_id'] ?? null), $amount,
            (string) ($data['currency'] ?? ''), $paid, $paid ? $this->id($p['payment_id'] ?? null) : null,
            in_array($data['status'] ?? '', ['expired', 'cancelled'], true));
    }
    public function webhook(Request $request): WebhookEvent
    {
        $signature = $request->header('X-Razorpay-Signature');
        abort_unless(is_string($signature) && hash_equals(hash_hmac('sha256', $request->getContent(), $this->config['webhook']), $signature), 401);
        $data = $this->body($request);
        $type = $data['event'] ?? '';
        $id = $this->qr
            ? (in_array($type, ['qr_code.credited', 'qr_code.closed'], true) ? $this->id(data_get($data, 'payload.qr_code.entity.id')) : null)
            : (in_array($type, ['payment_link.paid', 'payment_link.expired', 'payment_link.cancelled'], true) ? $this->id(data_get($data, 'payload.payment_link.entity.id')) : null);
        // Razorpay's event header is not part of the signed body. Hash raw signed bytes.
        $review = match ($type) {
            'refund.processed' => $this->id(data_get($data, 'payload.refund.entity.payment_id')),
            'payment.dispute.created' => $this->id(data_get($data, 'payload.dispute.entity.payment_id')),
            default => null,
        };
        return new WebhookEvent(hash('sha256', $request->getContent()), $id, $review);
    }
}
