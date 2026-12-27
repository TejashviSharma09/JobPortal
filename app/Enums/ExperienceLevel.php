<?php

namespace App\Enums;

enum ExperienceLevel: string
{
    case Entry = 'entry';
    case Intermediate = 'intermediate';
    case Senior = 'senior';

    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $level) {
            $options[$level->label()] = $level->value;
        }

        return $options;
    }

    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
