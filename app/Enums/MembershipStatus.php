<?php

namespace App\Enums;

enum MembershipStatus: string
{
    case Active = 'active';
    case Invited = 'invited';
    case Suspended = 'suspended';
    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
