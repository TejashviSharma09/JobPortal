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

        // $jobs = Job::query();
        // $jobs
        // ->when(request("search"), function($query){
        //     // $query->where("title", "like", "%".request("search")."%")
        //     // ->orWhere("description", "like", "%".request("search")."%");
        //     $query->where(function($query){
        //         $query->where("title", "like", "%".request("search")."%")
        //         ->orWhere("description", "like", "%".request("search")."%");
        //     }); 
        // })
        // ->when(request("min_salary"), function($query) {
        //     $query->where("salary", ">=", request("min_salary"));
        // })
        // ->when(request("max_salary"), function($query) {
        //     $query->where("salary", "<=", request("max_salary"));
        // })->when(request("experience"), function($query) {
        //     $query->where("experience", request("experience"));
        // })->when(request("category"), function($query) {
        //     $query->where("category", request("category"));
        // });

        // $filters = request()->only("search", "min_salary", "max_salary", "experience", "category");
        // $jobs = Job::query()->filter($filters);
        // $jobs = Job::with("employer")->filter($filters);
        // $jobs = Job::with("employer")
        //     ->filter($request->validated());

        // dd($jobs->get());
        // return view("jobs.index", ["jobs" => $jobs->get()]);

        $filters = $request->validated();
        // $jobs = Job::with('employer')
        $jobs = Job::query()->cardColumns()
            ->with('employer:id,company_name,user_id')
            ->filter($filters)
            ->latest()
            ->orderByDesc('id')
            ->paginate(15)
            ->appends($filters);
        
        return view('jobs.index', compact('jobs'));
        
    }

    /**
     * Display the specified resource.
     */
    public function show(Job $job)
    {
        $this->authorize('view', $job); 
        
        /*
        // return view("jobs.show", compact("job"));
        return view("jobs.show", [
            // "job" => $job->load("employer"), 
            "job" => $job->load("employer.jobs"), 
        ]);
        */

        // $job->load("employer"); 
        $job->loadMissing("employer"); 
        $relatedJobs = $job->employer->jobs()
        ->where('id', '!=', $job->id)
        ->latest()
        ->orderByDesc('id')
        ->limit(5)
        ->get(['id', 'title', 'salary', 'created_at']);

    return view('jobs.show', compact('job', 'relatedJobs'));
    }

}
