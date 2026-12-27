<?php
namespace App\Payments\Contracts;

use App\Models\PaymentOrder;
use App\Payments\DTO\{Checkout, PaymentSnapshot, WebhookEvent};
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function create(PaymentOrder $order): Checkout;
    public function inspect(string $id): PaymentSnapshot;
    public function capture(PaymentOrder $order): PaymentSnapshot;
    public function webhook(Request $request): WebhookEvent;
}
