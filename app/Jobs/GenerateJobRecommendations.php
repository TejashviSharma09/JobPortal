<?php

namespace App\Jobs;

use App\Models\CandidateProfile;
use App\Models\User;
use App\Services\JobRecommendations;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GenerateJobRecommendations implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $profileId) {}

    public function uniqueId(): string
    {
        return (string) $this->profileId;
    }

    public function uniqueVia(): Repository
    {
        return Cache::store(config('recruitment.coordination_store'));
    }

    public function tags(): array
    {
        return ['recruitment', 'job-recommendations'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function handle(JobRecommendations $recommendations): void
    {
        try {
            $source = CandidateProfile::find($this->profileId);
            if (!$source) {
                return;
            }
            DB::transaction(function () use ($source, $recommendations) {
                $user = User::query()->lockForUpdate()->find($source->user_id);
                $profile = CandidateProfile::where('user_id', $source->user_id)->whereKey($source->id)->lockForUpdate()->first();
                if (!$user?->hasVerifiedEmail() || !$profile?->recommendations_enabled) {
                    return;
                }
                if ($profile->recommendations_generated_at && $profile->recommendations_generated_at->gt(now()->subDay())) {
                    return;
                }
                $recommendations->refresh($profile);
            }, 3);
        } catch (Throwable) {
            throw new RuntimeException('Job recommendation generation failed.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Job recommendation generation exhausted its attempts.');
    }
}
