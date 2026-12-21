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
            $options[ucfirst($level->value)] = $level->value;
        }

        return $options;
    }
}