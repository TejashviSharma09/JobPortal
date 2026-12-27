<?php

namespace App\Enums;

enum EvaluationRecommendation: string
{
    case Advance = 'advance';
    case Hold = 'hold';
    case Reject = 'reject';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }
}
