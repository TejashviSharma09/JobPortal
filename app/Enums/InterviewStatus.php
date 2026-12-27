<?php

namespace App\Enums;

enum InterviewStatus: string
{
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
