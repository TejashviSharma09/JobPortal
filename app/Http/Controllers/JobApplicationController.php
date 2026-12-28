<?php

namespace App\Http\Controllers;

use App\Actions\SubmitJobApplication;
use App\Exceptions\DuplicateApplicationException;
use App\Http\Requests\StoreJobApplicationRequest;
use App\Models\Job;
use Illuminate\Http\Request;

class JobApplicationController extends Controller
{

    public function create(Job $job, Request $request)
    {
        $this->authorize("apply", $job); 
        $job->loadMissing(['company', 'categoryRecord', 'locationRecord']);
        $resumes = $request->user()->resumes()->where('disk', 'private')->where('mime_type', 'application/pdf')
            ->where('path', 'like', 'resumes/users/'.$request->user()->id.'/%')
            ->orderByDesc('resumes.id')->limit(20)->get();

        return view('job_application.create', compact('job', 'resumes'));
    }

    public function store(Job $job, StoreJobApplicationRequest $request, SubmitJobApplication $submit)
    {
        
        try {
            $submit->execute($request->user(), $job, $request->validated(), $request->file('cv')); 
        } catch (DuplicateApplicationException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }
            return redirect()->route('my-job-applications.index')->with('error', $exception->getMessage());
        }

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        // A recruiter may close the job immediately after commit. The
        // candidate's own history remains reachable regardless.
        return redirect()->route('my-job-applications.index')->with('success', __('Thank you! Job application submitted.'));
    }
    
}
