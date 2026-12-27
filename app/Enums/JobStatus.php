<?php

namespace App\Enums;

enum JobStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Rejected = 'rejected';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Closed = 'closed';
    case Expired = 'expired';

    public function label(): string
    {
        return __(ucfirst(str_replace('_', ' ', $this->value)));
    }
}
