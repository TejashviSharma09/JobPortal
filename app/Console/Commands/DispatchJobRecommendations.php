<?php

namespace App\Console\Commands;

use App\Jobs\GenerateJobRecommendations;
use App\Models\CandidateProfile;
use Illuminate\Console\Command;
use Throwable;

class DispatchJobRecommendations extends Command
{
    protected $signature = 'search:dispatch-recommendations';
    protected $description = 'Queue recommendations for opted-in candidates with skills';

    public function handle(): int
    {
        $failed = 0;
        CandidateProfile::where('recommendations_enabled', true)->whereHas('skills')
            ->whereHas('user', fn ($user) => $user->whereNotNull('email_verified_at'))
            ->where(fn ($q) => $q->whereNull('recommendations_generated_at')
                ->orWhere('recommendations_generated_at', '<=', now()->subDay()))
            ->select('id')->chunkById(100, function ($profiles) use (&$failed) {
                foreach ($profiles as $profile) {
                    try {
                        GenerateJobRecommendations::dispatch($profile->id)->onQueue('default')->afterCommit();
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });
        $this->info("Dispatch failures: {$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
