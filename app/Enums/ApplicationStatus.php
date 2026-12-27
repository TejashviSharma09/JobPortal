<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Applied = 'applied';
    case UnderReview = 'under_review';
    case Shortlisted = 'shortlisted';
    case InterviewScheduled = 'interview_scheduled';
    case OfferExtended = 'offer_extended';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }

    /** @return list<self> */
    public function recruiterTransitions(): array
    {
        return match ($this) {
            self::Applied => [self::UnderReview, self::Rejected],
            self::UnderReview => [self::Shortlisted, self::Rejected],
            self::Shortlisted => [self::InterviewScheduled, self::Rejected],
            self::InterviewScheduled => [self::OfferExtended, self::Rejected],
            self::OfferExtended => [self::Hired, self::Rejected],
            self::Hired, self::Rejected, self::Withdrawn => [],
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Hired, self::Rejected, self::Withdrawn], true);
    }

    /** Bounded triage only; interviewing, offering and hiring are individual decisions. */
    public static function bulkTargets(): array
    {
        return [self::UnderReview, self::Shortlisted, self::Rejected];
    }

    public function canWithdraw(): bool
    {
        return in_array($this, [self::Applied, self::UnderReview, self::Shortlisted,
            self::InterviewScheduled, self::OfferExtended], true);
    }
}
