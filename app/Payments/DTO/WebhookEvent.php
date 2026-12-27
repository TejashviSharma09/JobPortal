<?php
namespace App\Payments\DTO;

final readonly class WebhookEvent
{
    public function __construct(public string $id, public ?string $externalId, public ?string $reviewTransactionId = null) {}
}
