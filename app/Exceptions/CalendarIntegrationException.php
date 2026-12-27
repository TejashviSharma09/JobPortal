<?php

namespace App\Exceptions;

use RuntimeException;

final class CalendarIntegrationException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Calendar integration: '.$reason);
    }
}
