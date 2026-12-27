<?php

namespace App\Events;

final readonly class JobModerationChanged
{
    public function __construct(public int $jobId, public ?int $companyId) {}
}
