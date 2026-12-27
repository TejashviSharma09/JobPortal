<?php

namespace App\Events;

final readonly class JobExpired
{
    public function __construct(public int $jobId, public ?int $companyId) {}
}
