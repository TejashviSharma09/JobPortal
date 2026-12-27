<?php
namespace App\Payments\DTO;

final readonly class PaymentSnapshot
{
    public function __construct(
        public string $externalId, public string $reference, public int $amount,
        public string $currency, public bool $paid, public ?string $transactionId = null,
        public bool $terminal = false,
    ) {}
}
