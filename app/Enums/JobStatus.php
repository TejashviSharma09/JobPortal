<?php

namespace App\Enums;

enum JobStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';
    case Expired = 'expired';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}