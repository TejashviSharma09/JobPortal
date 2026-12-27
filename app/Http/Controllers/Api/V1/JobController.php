<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\JobIndexRequest;
use App\Http\Resources\Api\V1\JobCollection;
use App\Http\Resources\Api\V1\JobDetailResource;
use App\Models\Job;
use Illuminate\Support\Facades\Gate;

class JobController extends Controller
{
    public function index(JobIndexRequest $request): JobCollection
    {
        Gate::authorize('viewAny', Job::class);

        $filters = $request->filters();
        $sort = $request->validated('sort', 'newest');
        $perPage = (int) $request->validated('per_page', 15);
        $page = (int) $request->validated('page', 1);

        // Use the same visibility and filter scopes as the Blade catalogue,
        // but keep API pagination/sorting independent of its fixed-page cache.
        $query = Job::query()->publiclyVisible()->cardColumns()->filter($filters)
            ->with(['company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city']);

        match ($sort) {
            'oldest' => $query->orderBy('published_at')->orderBy('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        $jobs = $query->paginate($perPage, ['*'], 'page', $page)
            ->appends($filters + ['sort' => $sort, 'per_page' => $perPage]);

        return new JobCollection($jobs);
    }

    public function show(string $job): JobDetailResource
    {
        // A private, expired or deleted job is indistinguishable from a missing one.
        $listing = Job::query()->publiclyVisible()->with([
            'company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city',
            'skills' => fn ($query) => $query->select('skills.id', 'skills.name')->orderBy('skills.id'),
        ])->findOrFail($job);

        abort_if(Gate::denies('view', $listing), 404);

        return new JobDetailResource($listing);
    }
}
