<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJobApplicationRequest;
use App\Models\Job;
use App\Services\CvStorageService;
use Illuminate\Http\Request;
use Throwable;
// use Illuminate\Foundation\Auth\Access\AuthorizesRequests; 
use Illuminate\Database\UniqueConstraintViolationException;

class JobApplicationController extends Controller
{
    // use AuthorizesRequests;

    public function create(Job $job)
    {
        $this->authorize("apply", $job); 
        $job->loadMissing(['company', 'categoryRecord', 'locationRecord']);
        return view("job_application.create", ["job" => $job]);
    }

    public function store(Job $job, StoreJobApplicationRequest $request, CvStorageService $cvStorage)
    {
        // $this->authorize("apply", $job); // authorized via StoreJobApplicationRequest 

        // $validatedData = $request->validate([
        //     "expected_salary" => 'required|numeric|min:1|max:1000000',
        //     "cv" => "required|file|mimes:pdf|max:2048"
        // ]);
        
        $validatedData = $request->validated();

        // $file = $request->file("cv");
        // $path = $file->store("cvs", "private");

        $path = $cvStorage->upload($request->file("cv"), $job->id); 

        try {
            // $job->jobApplications()->create([
            //     "user_id" => $request->user()->id,  
            //     "expected_salary" => $validatedData["expected_salary"],
            //     "cv_path" => $path,
            // ]);
            $application = $job->jobApplications()->make([
                'expected_salary' => $validatedData['expected_salary'],
             ]);
            $application->user()->associate($request->user());
            $application->cv_path = $path;

            if (!$application->save()) {
                throw new \RuntimeException('Application could not be saved.');
            }
        } catch (UniqueConstraintViolationException $exception) {
            $cvStorage->cleanUp($path);

            // The database, not the pre-insert policy check, wins concurrent submissions.
            if ($job->jobApplications()->where('user_id', $request->user()->id)->exists()) {
                return redirect()->route('jobs.show', $job)
                    ->with('error', 'You have already applied for this job.');
            }

            throw $exception;
        } catch (Throwable $exception) {
            $cvStorage->cleanUp($path); 

            throw $exception;
        }


        return redirect()->route("jobs.show", $job)
            ->with("success", "Thank you! Job application submitted."); 
    }

    public function destroy(string $id)
    {
        //
    }
}
