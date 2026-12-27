<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

final class PublicJobCatalogue
{
    public function __construct(private RecruitmentCache $cache) {}

    private function cards(): Builder
    {
        return Job::query()->publiclyVisible()->cardColumns()
            ->with(['company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city'])
            ->latest()->orderByDesc('id');
    }

    public function page(array $filters, int $page): LengthAwarePaginator
    {
        $live = fn () => $this->cards()->filter($filters)->paginate(15, ['*'], 'page', $page)->appends($filters);
        // Only the unfiltered first page has a fixed, bounded cache key.
        if ($page !== 1 || array_filter($filters, fn ($value) => $value !== null) || !$this->cache->enabled()) {
            return $live();
        }

        $data = $this->cache->remember('public:catalogue', config('recruitment_cache.catalogue_ttl'), function () {
            $query = Job::query()->publiclyVisible();

            return [
                'total' => (clone $query)->count(),
                'ids' => $query->latest()->orderByDesc('id')->limit(15)->pluck('job_listings.id')->all(),
            ];
        });

        // Never hydrate from cached models/HTML. The live visibility scope is
        // enforced even if invalidation failed or expiry occurred without a write.
        $jobs = $this->cards()->whereIn('job_listings.id', $data['ids'])->get();
        if ($jobs->count() !== min(15, $data['total'])) {
            return $live();
        }

        return (new Paginator($jobs, $data['total'], 15, 1, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]))->appends($filters);
    }

    public function related(Job $job): Collection
    {
        $companyId = (int) $job->company_id;
        $query = fn () => $this->cards()->where('job_listings.company_id', $companyId)
            ->where('job_listings.id', '!=', $job->id);
        $live = fn () => $query()->limit(5)->get();
        if (!$this->cache->enabled()) {
            return $live();
        }

        // One pool per company, not one cache key per job. Six suffices after
        // excluding the current listing.
        $pool = $this->cache->remember('public:related:'.$companyId, config('recruitment_cache.related_ttl'),
            fn () => Job::query()->publiclyVisible()->where('company_id', $companyId)
                ->latest()->orderByDesc('id')->limit(6)->pluck('job_listings.id')->all());
        $ids = array_slice(array_values(array_filter($pool, fn ($id) => (int) $id !== (int) $job->id)), 0, 5);
        $jobs = $query()->whereIn('job_listings.id', $ids)->get();

        return $jobs->count() === count($ids) ? $jobs : $live();
    }
}
