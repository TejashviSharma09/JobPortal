<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Services\CvStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MyJobApplicationController extends Controller
{
    public function index()
    {

        $this->authorize("viewAny", JobApplication::class); 

        /*
        return view("my_job_application.index", 
        [
            'applications' => auth()->user()->jobApplications()
                // ->with("job") // this fetches employer for each x-job-card 
                // ->with("job.employer") // implicitly fetched both job & employer 
                // ->with("job", "job.employer") // this fetches it before the card hence reducing number of queries 
                ->with([
                    "job" => fn($query) => $query->withCount("jobApplications")
                        ->withAvg("jobApplications", "expected_salary")
                        ->withTrashed(),
                    "job.employer"
                ])  
                ->latest()->get() 
        ]); 
        */

        $applications = auth()->user()->jobApplications()
                    // ->with([
                    //     "job" => fn($query) => $query->withCount("jobApplications")
                    //                 ->withAvg("jobApplications", "expected_salary")
                    //                 ->withTrashed(),
                    //     "job.employer"
                    // ])
                    // ->latest()
                    // ->orderByDesc('id')
                    // ->paginate(15);
                    ->select(['id', 'user_id', 'job_id', 'expected_salary', 'expected_salary_amount', 'expected_salary_currency', 'expected_salary_period', 'created_at'])
                    ->with([
                        'job' => fn ($query) => $query->tenantResolved()->cardColumns()
                            ->withCount('jobApplications')
                            ->withAvg([
                                'jobApplications' => fn ($applications) => 
                                    $applications
                                    ->whereNull('expected_salary_amount')
                                    ->whereNull('expected_salary_currency')
                                    ->whereNull('expected_salary_period')
                                ], 
                            'expected_salary'),
                        'job.company:id,name',
                        'job.employer:id,company_name,company_id',
                        'job.categoryRecord:id,name',
                        'job.locationRecord:id,country_code,region,city'
                    ])
                    ->latest()
                    ->orderByDesc('id')
                    ->paginate(15);
        return view("my_job_application.index", compact("applications"));
    }

    /* 
    $jobApplication wont work here it needs to be $myJobApplication as the route is my-job-applications for correct binding. 
    Verify with 'php artisan route:list' 
    the route parameter from snake( my-job-applications/{my_job_application} ) to camel case($myJobApplication) 
    */ 
    // public function destroy(JobApplication $jobApplication)  
    public function destroy(JobApplication $myJobApplication, CvStorageService $cvStorage)
    {
        // dd($jobApplication);
        // dd($myJobApplication);

        $path = DB::transaction(function () use ($myJobApplication) {
            $application = JobApplication::query()->lockForUpdate()->findOrFail($myJobApplication->id);
            $this->authorize('delete', $application);
            $application->delete();
            return $application->cv_path;
        });

        $cvStorage->cleanup($path);

        return redirect()->back()->with([
            "success" => "Job application removed."
        ]);
    }
}
