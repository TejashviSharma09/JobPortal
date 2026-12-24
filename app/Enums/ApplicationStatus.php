<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Applied = 'applied';
    case UnderReview = 'under_review';
    case Shortlisted = 'shortlisted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /** @return list<self> */
    public function recruiterTransitions(): array
    {
        return match ($this) {
            self::Applied => [self::UnderReview, self::Rejected],
            self::UnderReview => [self::Shortlisted, self::Rejected],
            self::Shortlisted => [self::Rejected],
            self::Rejected, self::Withdrawn => [],
        };
    }

    public function canWithdraw(): bool
    {
        return in_array($this, [self::Applied, self::UnderReview, self::Shortlisted], true);
    }
}