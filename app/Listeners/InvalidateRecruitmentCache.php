<?php

namespace App\Listeners;

use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationSubmitted;
use App\Events\JobClosed;
use App\Events\JobExpired;
use App\Events\JobPublished;
use App\Events\JobModerationChanged;
use App\Services\RecruitmentCache;

final class InvalidateRecruitmentCache
{
    // Discovered synchronous listener; all events originate in CommittedEvents.
    public function handle(JobPublished|JobClosed|JobExpired|JobModerationChanged|ApplicationSubmitted|ApplicationStatusChanged $event): void
    {
        $cache = app(RecruitmentCache::class);
        if ($event instanceof JobPublished || $event instanceof JobClosed || $event instanceof JobExpired || $event instanceof JobModerationChanged) {
            $cache->invalidate('public:catalogue');
            if ($event->companyId !== null) {
                $cache->invalidate('public:related:'.$event->companyId);
            }
        }
        if ($event->companyId !== null) {
            $cache->invalidate('company:counts:'.$event->companyId);
        }
    }
}
