<?php

namespace App\Events;

final readonly class ApplicationSubmitted
{
    public function __construct(
        public int $applicationId,
        public int $jobId,
        public ?int $companyId,
        public int $historyId,
    ) {}
}
