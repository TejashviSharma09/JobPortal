<?php
namespace App\Payments\DTO;

final readonly class Checkout
{
    public function __construct(public string $externalId, public ?string $url = null, public ?string $qrUrl = null) {}
}
