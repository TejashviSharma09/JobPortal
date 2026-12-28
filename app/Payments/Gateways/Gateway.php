<?php
namespace App\Payments\Gateways;

use App\Models\PaymentOrder;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\DTO\PaymentSnapshot;
use App\Payments\GatewayFailure;
use Illuminate\Http\Client\{PendingRequest, Response, ConnectionException};
use Illuminate\Support\Facades\Http;

abstract class Gateway implements PaymentGateway
{
    public function __construct(protected array $config) {}

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(3)->timeout(12)->withoutRedirecting();
    }

    protected function data(Response $response): array
    {
        if (!$response->successful() || !is_array($data = $response->json())) throw new GatewayFailure('provider_response');
        return $data;
    }

    protected function id(mixed $id): string
    {
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,180}$/D', $id)) throw new GatewayFailure('provider_identifier');
        return $id;
    }

    protected function amount(mixed $amount): int
    {
        if (!is_int($amount) || $amount < 1) throw new GatewayFailure('provider_amount');
        return $amount;
    }

    protected function url(mixed $url, array $hosts): string
    {
        $p = is_string($url) ? parse_url($url) : false;
        if (!$p || ($p['scheme'] ?? '') !== 'https' || !in_array($p['host'] ?? '', $hosts, true)
            || isset($p['user']) || isset($p['pass']) || isset($p['port'])) throw new GatewayFailure('provider_url');
        return $url;
    }

    protected function body(\Illuminate\Http\Request $request): array
    {
        try { $data = json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { abort(400); }
        abort_unless(is_array($data), 400);
        return $data;
    }

    public function capture(PaymentOrder $order): PaymentSnapshot
    {
        return $this->inspect($order->external_id);
    }

    protected function returnUrl(PaymentOrder $order): string
    {
        if (app()->bound('request') && request()->is('api/v1/spa/*')) {
            return \App\Services\Auth\SpaFrontend::url('/recruiter/payments/'.$order->id);
        }
        return rtrim(config('app.url'), '/').route('payments.show', $order->id, false);
    }
}
