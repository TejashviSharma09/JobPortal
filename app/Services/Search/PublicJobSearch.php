<?php

namespace App\Services\Search;

use App\Models\Job;
use Throwable;

final class PublicJobSearch
{
    // Bounded relevance window. Search backend can suggest IDs, never data.
    public function results(string $term): array
    {
        $backend = config('scout.driver');
        if ($backend === 'meilisearch' || ($backend === 'database'
            && in_array((new Job)->getConnection()->getDriverName(), ['mysql', 'mariadb'], true))) {
            try {
                $ids = Job::search($term)->take(200)->keys()->map(fn ($id) => (int) $id)->filter()->unique()->values();
                $rows = $this->cards()->whereIn('job_listings.id', $ids)->get()->keyBy('id');
                return ['rows' => $ids->map(fn ($id) => $rows->get($id))->filter()->values(), 'backend' => $backend];
            } catch (Throwable) {
                // Search outage must not take down the catalogue. No raw engine
                // exception or credential is returned to the caller.
            }
        }
        return ['rows' => $this->cards()->filter(['search' => $term])
            ->orderByDesc('published_at')->orderByDesc('id')->limit(200)->get(), 'backend' => 'sql-fallback'];
    }

    private function cards(): \Illuminate\Database\Eloquent\Builder
    {
        return Job::query()->publiclyVisible()->cardColumns()
            ->with(['company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city']);
    }
}
