<?php

namespace App\Enums;

enum WorkArrangement: string
{
    case OnSite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
