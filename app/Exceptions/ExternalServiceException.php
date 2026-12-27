<?php

namespace App\Exceptions;

use RuntimeException;

final class ExternalServiceException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        // Never attach the upstream request, response, token or exception.
        parent::__construct('GitHub profile lookup failed: '.$reason);
    }
}
