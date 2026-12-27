<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobFilterRequest;
use App\Models\Job;
use App\Services\PublicJobCatalogue;
use App\Services\JobSearchFilters;
use App\Models\Skill;
use App\Models\Location;
use Illuminate\Pagination\Paginator;

class JobController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(JobFilterRequest $request, PublicJobCatalogue $catalogue)
    {   
        $this->authorize('viewAny', Job::class);
        $filters = JobSearchFilters::normalize($request->validated());
 
        $jobs = $catalogue->page($filters, Paginator::resolveCurrentPage());

        $skills = Skill::orderBy('name')->limit(100)->get()->merge(Skill::whereIn('id', $filters['skills'] ?? [])->get())->unique('id')->sortBy('name');
        $locations = Location::orderBy('city')->limit(100)->get()->merge(Location::whereKey($filters['location_id'] ?? 0)->get())->unique('id')->sortBy('city');
        return view('jobs.index', compact('jobs', 'filters', 'skills', 'locations'));
        
    }

    /**
     * Display the specified resource.
     */
    public function show(Job $job, PublicJobCatalogue $catalogue)
    {
        abort_unless(Job::publiclyVisible()->whereKey($job->id)->exists(), 404);
        $this->authorize('view', $job);
        $job->load(['company', 'categoryRecord', 'locationRecord', 'skills:id,name']);
        $relatedJobs = $catalogue->related($job);

        $isSaved = auth()->user()?->savedJobs()->where('job_id', $job->id)->exists() ?? false;

        return view('jobs.show', compact('job', 'relatedJobs', 'isSaved'));
    }

}
