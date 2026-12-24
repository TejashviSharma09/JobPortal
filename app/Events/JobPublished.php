<?php

namespace App\Events;

final readonly class JobPublished
{
    public function __construct(
        public int $jobId,
        public ?int $companyId,
    ) {}
}
