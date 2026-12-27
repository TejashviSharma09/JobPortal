<?php

namespace App\Enums;

enum MembershipRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Recruiter = 'recruiter';
    case Viewer = 'viewer';

    public function canRecruit(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Recruiter], true);
    }

    public static function recruitingValues(): array
    {
        return array_values(array_map(
            fn (self $role) => $role->value,
            array_filter(self::cases(), fn (self $role) => $role->canRecruit()),
        ));
    }

    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
