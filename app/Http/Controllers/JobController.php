<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobFilterRequest;
use App\Models\Job;
use App\Services\PublicJobCatalogue;
use Illuminate\Pagination\Paginator;

class JobController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(JobFilterRequest $request, PublicJobCatalogue $catalogue)
    {   
        $this->authorize('viewAny', Job::class);
        $filters = $request->validated();
 
        $jobs = $catalogue->page($filters, Paginator::resolveCurrentPage());

        return view('jobs.index', compact('jobs'));
        
    }

    /**
     * Display the specified resource.
     */
    public function show(Job $job, PublicJobCatalogue $catalogue)
    {
        abort_unless(Job::publiclyVisible()->whereKey($job->id)->exists(), 404);
        $this->authorize('view', $job);
        $job->load(['company', 'categoryRecord', 'locationRecord']);
        $relatedJobs = $catalogue->related($job);

        $isSaved = auth()->user()?->savedJobs()->where('job_id', $job->id)->exists() ?? false;

        return view('jobs.show', compact('job', 'relatedJobs', 'isSaved'));
    }

}
