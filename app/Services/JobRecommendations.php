<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\Job;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class JobRecommendations
{
    public static function skillIds(CandidateProfile $profile): array
    {
        return $profile->skills()->orderBy('skills.id')->pluck('skills.id')->map(fn ($id) => (int) $id)->all();
    }

    public static function signature(array $skillIds): string
    {
        return hash('sha256', implode(',', $skillIds));
    }

    public function matching(CandidateProfile $profile, array $skills): Builder
    {
        return Job::query()->publiclyVisible()
            ->whereDoesntHave('jobApplications', fn (Builder $application) => $application->where('user_id', $profile->user_id))
            ->whereHas('skills', fn (Builder $query) => $query->whereIn('skills.id', $skills));
    }

    // Caller locks the user and profile; unrelated profile changes never reveal private data.
    public function refresh(CandidateProfile $profile): void
    {
        $skills = self::skillIds($profile);
        $rows = $skills ? $this->matching($profile, $skills)
            ->select('job_listings.id')->withCount(['skills as match_count' => fn (Builder $query) => $query->whereIn('skills.id', $skills)])
            ->orderByDesc('match_count')->orderByDesc('job_listings.published_at')->orderByDesc('job_listings.id')
            ->limit(50)->get()->map(fn ($job) => [
                'candidate_profile_id' => $profile->id, 'job_id' => $job->id, 'score' => $job->match_count,
            ])->all() : [];
        DB::table('candidate_job_recommendations')->where('candidate_profile_id', $profile->id)->delete();
        if ($rows) {
            DB::table('candidate_job_recommendations')->insert($rows);
        }
        $profile->forceFill(['recommendations_generated_at' => now(), 'recommendations_signature' => self::signature($skills)])->saveOrFail();
    }

    public function page(CandidateProfile $profile)
    {
        $skills = self::skillIds($profile);
        $query = $this->matching($profile, $skills)->cardColumns()
            ->with(['company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city'])
            ->withCount(['skills as match_count' => fn (Builder $query) => $query->whereIn('skills.id', $skills)]);
        if (!$profile->recommendations_enabled || !$skills || $profile->recommendations_signature !== self::signature($skills)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('job_listings.id', DB::table('candidate_job_recommendations')
                ->where('candidate_profile_id', $profile->id)->select('job_id'));
        }

        return $query->orderByDesc('match_count')->orderByDesc('job_listings.published_at')->orderByDesc('job_listings.id')->paginate(15);
    }
}
