<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobPostRequest;
use App\Models\Job;
use Illuminate\Http\Request;

class EmployerJobPostController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $this->authorize('viewAnyEmployer', Job::class); 

        /*
        return view("employer_job_post.index", [
            "jobs" => auth()->user()->employer
                ->jobs()
                // ->with(["employer", "jobApplications", "jobApplications.user"])
                ->with(["employer", "jobApplications.user"])
                ->withTrashed() 
                ->latest()
                ->get(),
        ]);
        */

        $jobs = auth()->user()->employer->jobs()
            // ->with('employer')
            ->cardColumns()
            ->with('employer:id,company_name,user_id')
            ->withCount('jobApplications')
            ->withTrashed()
            ->latest()
            ->orderByDesc('id')
            ->paginate(5);

        return view('employer_job_post.index', compact('jobs'));
    }

    public function applications(Job $job)
    {
        $this->authorize('viewApplications', $job);

        $applications = $job->jobApplications()
            ->select(['id', 'job_id', 'user_id', 'expected_salary', 'cv_path', 'created_at'])
            ->with('user:id,name')
            // ->latest()   // ID is unique and non-null; timestamps in the legacy schema are nullable. 
            ->orderByDesc('id')
            // ->paginate(10);
            ->cursorPaginate(10);

        return view(
            'employer_job_post.applications',
            compact('job', 'applications')
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $this->authorize('create', Job::class); 

        return view("employer_job_post.create"); 
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(JobPostRequest $request)
    {
        // $this->authorize('create', Job::class);  // adding the authorization in JobPostRequest as in this endpoint we got access to $request and coz request authorization will be excuted before request validation 

        // $request->user()
        auth()->user()->employer->jobs()->create( 
            $request->validated()
        );

        return redirect()->route("employer-job-post.index")
            ->with("success", "Job create successfully"); 
    }

    public function edit(Job $employerJobPost)
    {
        $this->authorize('update', $employerJobPost); 

        // dd($employerJobPost);
        return view("employer_job_post.edit", ["job" => $employerJobPost]); 
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(JobPostRequest $request, Job $employerJobPost)
    {
        // $this->authorize('update', $employerJobPost);  // adding the authorization in JobPostRequest as in this endpoint we got access to $request and coz request authorization will be excuted before request validation 

        $employerJobPost->update(
            $request->validated()
        );

        return redirect()->route("employer-job-post.index")
            ->with("success", "Job updated successfully!"); 
    }

    public function restore(Job $job)
    {
        $this->authorize('restore', $job);

        $job->restore();

        return redirect()->route('employer-job-post.index')
            ->with('success', 'Job restored.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Job $employerJobPost)
    {
        $this->authorize('delete', $employerJobPost); 

        $employerJobPost->delete(); 

        return redirect()->route("employer-job-post.index")
            ->with("success", "Job deleted.");
    }
}
