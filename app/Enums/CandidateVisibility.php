<?php

namespace App\Enums;

enum CandidateVisibility: string
{
    case Private = 'private';
    case Recruiters = 'recruiters';
    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
