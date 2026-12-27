<?php

namespace App\Enums;

enum EmploymentType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Contract = 'contract';
    case Internship = 'internship';
    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
