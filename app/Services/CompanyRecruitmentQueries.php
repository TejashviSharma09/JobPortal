<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\Job;
use Illuminate\Contracts\Pagination\CursorPaginator;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class CompanyRecruitmentQueries
{

    // Explicit selection is authorized every time; no ambient session tenant is trusted.
    public function selectCompany(User $actor, mixed $id = null): ?Company
    {
        abort_unless($actor->hasVerifiedEmail(), 403);
        $companies = $actor->activeRecruitingCompanies();

        if ($id !== null && $id !== '') {
            abort_unless(is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0, 403);
            $company = $companies->whereKey((int) $id)->first();
            abort_unless($company, 403);
            Gate::forUser($actor)->authorize('viewRecruitment', $company);

            return $company;
        }

        $options = $companies->limit(2)->get();

        if ($options->count() !== 1) {
            return null;
        }

        $company = $options->first();
        Gate::forUser($actor)->authorize('viewRecruitment', $company);

        return $company;
    }

    public function jobs(User $actor, Company $company, int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewRecruitment', $company);

        return $company->jobs()
            ->tenantResolved()
            ->cardColumns()
            ->addSelect(['job_listings.submitted_at', 'job_listings.reviewed_at',
                'job_listings.review_version', 'job_listings.rejection_reason', 'job_listings.scheduled_publish_at'])
            ->withTrashed()
            ->filter(['search' => $filters['search'] ?? null])
            ->when(($filters['archive'] ?? null) === 'active', fn ($query) => $query->withoutTrashed())
            ->when(($filters['archive'] ?? null) === 'archived', fn ($query) => $query->onlyTrashed())
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->forEffectiveStatus(JobStatus::from($status)))
            ->with([
                'company:id,name',
                'creator:id,name',
                'categoryRecord:id,name',
                'locationRecord:id,country_code,region,city',
            ])
            ->withCount('jobApplications')
            ->latest('job_listings.created_at')
            ->orderByDesc('job_listings.id')
            ->paginate($perPage)->appends($filters);
    }

    public function companyCounts(User $actor, Company $company): array
    {
        Gate::forUser($actor)->authorize('viewRecruitment', $company);

        return $this->loadCounts($company);
    }

    public function cachedCompanyCounts(User $actor, Company $company): array
    {
        // Authorization is always live, including on a cache hit.
        Gate::forUser($actor)->authorize('viewRecruitment', $company);

        $counts = app(RecruitmentCache::class)->remember(
            'company:counts:'.$company->id,
            config('recruitment_cache.counts_ttl'),
            fn () => $this->loadCounts($company),
        );
        // Prior-release cache entries may omit newly introduced status keys.
        $counts['statuses'] = array_replace(
            array_fill_keys(array_column(ApplicationStatus::cases(), 'value'), 0),
            $counts['statuses'],
        );

        return $counts;
    }

    private function loadCounts(Company $company): array
    {
        $byStatus = $company->jobApplications()
            ->selectRaw('job_applications.status, COUNT(*) AS total')
            ->groupBy('job_applications.status')->pluck('total', 'status');
        $statuses = [];
        foreach (ApplicationStatus::cases() as $status) {
            $statuses[$status->value] = (int) ($byStatus[$status->value] ?? 0);
        }

        return [
            'jobs' => $company->jobs()->tenantResolved()->withTrashed()->count(),
            'applications' => array_sum($statuses),
            'statuses' => $statuses,
        ];
    }

    public function jobApplications(User $actor, Job $job, ?ApplicationStatus $status = null): CursorPaginator
    {
        Gate::forUser($actor)->authorize('viewApplications', $job);

        return $job->jobApplications()
            ->select(['id', 'job_id', 'user_id', 'status', 'withdrawn_at', 'expected_salary', 'expected_salary_amount', 'expected_salary_currency', 'expected_salary_period', 'cv_path', 'created_at'])
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->with(['user:id,name', 'user.candidateProfile' => fn ($query) => $query->discoverable()->select(['id', 'user_id'])])
            ->orderByDesc('id')
            ->cursorPaginate(10)->appends($status ? ['status' => $status->value] : []);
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
                'job_applications.status',
            ])
            ->with(['user:id,name', 'job:id,title,company_id,deleted_at'])
            ->when($skillSlug !== null, function ($query) use ($skillSlug) {
                $query->whereHas('user.candidateProfile', fn ($profile) => $profile->discoverable()
                    ->whereHas('skills', fn ($skills) => $skills->where('skills.slug', $skillSlug)));
            })
            ->latest('job_applications.created_at')
            ->orderByDesc('job_applications.id')
            ->paginate(15);
    }
}