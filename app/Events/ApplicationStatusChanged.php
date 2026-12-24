<?php

namespace App\Events;

final readonly class ApplicationStatusChanged
{
    public function __construct(
        public int $applicationId,
        public int $jobId,
        public ?int $companyId,
        public int $historyId,
        public string $fromStatus,
        public string $toStatus,
    ) {}
}
