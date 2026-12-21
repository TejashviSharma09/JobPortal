<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class CompanyRecruitmentQueries
{
    public function jobs(User $actor, Company $company): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewRecruitment', $company);

        return $company->jobs()
            ->withTrashed()
            ->with([
                'creator:id,name',
                'categoryRecord:id,name',
                'locationRecord:id,country_code,region,city',
            ])
            ->withCount('jobApplications')
            ->latest('job_listings.created_at')
            ->orderByDesc('job_listings.id')
            ->paginate(15);
    }

    public function applications(
        User $actor,
        Company $company,
        ?string $skillSlug = null,
    ): LengthAwarePaginator {
        Gate::forUser($actor)->authorize('viewRecruitment', $company);

        return $company->jobApplications()
            ->select([
                'job_applications.id',
                'job_applications.job_id',
                'job_applications.user_id',
                'job_applications.created_at',
            ])
            ->with(['user:id,name', 'job:id,title,company_id,deleted_at'])
            ->when($skillSlug !== null, function ($query) use ($skillSlug) {
                $query->whereHas('user.candidateProfile.skills', function ($skills) use ($skillSlug) {
                    $skills->where('skills.slug', $skillSlug);
                });
            })
            ->latest('job_applications.created_at')
            ->orderByDesc('job_applications.id')
            ->paginate(15);
    }
}