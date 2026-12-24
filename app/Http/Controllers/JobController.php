<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobFilterRequest;
use App\Models\Job;
use Illuminate\Http\Request;

class JobController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(JobFilterRequest $request)
    {   
        $this->authorize('viewAny', Job::class);
        $filters = $request->validated();
 
        // dd($jobs->get());
        // return view("jobs.index", ["jobs" => $jobs->get()]);
        $jobs = Job::query()->publiclyVisible()->cardColumns()
            ->with(['company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city'])
            ->filter($filters)->latest()->orderByDesc('id')->paginate(15)->appends($filters);
        
        return view('jobs.index', compact('jobs'));
        
    }

    /**
     * Display the specified resource.
     */
    public function show(Job $job)
    {
        abort_unless(Job::publiclyVisible()->whereKey($job->id)->exists(), 404);
        $this->authorize('view', $job);
        $job->load(['company', 'categoryRecord', 'locationRecord']);
        $relatedJobs = $job->company->jobs()->publiclyVisible()->cardColumns()
            ->where('job_listings.id', '!=', $job->id)
            ->with(['company:id,name', 'categoryRecord:id,name', 'locationRecord:id,country_code,region,city'])->latest()->orderByDesc('id')->limit(5)->get();

        return view('jobs.show', compact('job', 'relatedJobs'));
    }

}
