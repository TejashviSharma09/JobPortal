<?php

namespace App\Console\Commands;

use App\Jobs\SendRecruitmentDigest;
use App\Models\CompanyMembership;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class DispatchRecruitmentDigests extends Command
{
    protected $signature = 'jobs:dispatch-digests {--date= : Completed UTC day (YYYY-MM-DD, defaults to yesterday)}';
    protected $description = 'Queue daily recruitment digests for opted-in active recruiters';

    public function handle(): int
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $day = $this->option('date') ?? $today->subDay()->toDateString();
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $day, 'UTC');
            if (!$date || $date->toDateString() !== $day || $date->gte($today) || $date->lt($today->subDays(30))) {
                throw new \InvalidArgumentException;
            }
        } catch (Throwable) {
            $this->error('Date must be a completed UTC day within the last 30 days.');
            return self::FAILURE;
        }

        $attempted = $failed = 0;
        CompanyMembership::query()->recruiting()->whereHas('user', fn ($query) => $query
            ->whereNotNull('email_verified_at')->where('recruitment_digest_enabled', true))
            ->select(['id', 'company_id', 'user_id'])->chunkById(100, function ($members) use ($day, &$attempted, &$failed) {
                foreach ($members as $member) {
                    try {
                        SendRecruitmentDigest::dispatch($member->company_id, $member->user_id, $day)
                            ->onQueue('notifications')->afterCommit();
                        $attempted++;
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        $this->info("Dispatch attempts: {$attempted}; failures: {$failed} (unique locks may suppress duplicates).");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
