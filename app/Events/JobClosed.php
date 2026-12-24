<?php

namespace App\Events;

final readonly class JobClosed
{
    public function __construct(
        public int $jobId,
        public ?int $companyId,
        public string $reason,
    ) {}
}
