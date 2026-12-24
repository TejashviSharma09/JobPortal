<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJobApplicationRequest;
use App\Models\Job;
use App\Models\User;
use App\Services\CvStorageService;
use App\Services\ResumeStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class JobApplicationController extends Controller
{
    // use AuthorizesRequests;

    public function create(Job $job, Request $request)
    {
        $this->authorize("apply", $job); 
        $job->loadMissing(['company', 'categoryRecord', 'locationRecord']);
        $resumes = $request->user()->resumes()->where('disk', 'private')->where('mime_type', 'application/pdf')
            ->where('path', 'like', 'resumes/users/'.$request->user()->id.'/%')
            ->orderByDesc('resumes.id')->limit(20)->get();

        return view('job_application.create', compact('job', 'resumes'));
    }

    public function store(Job $job, StoreJobApplicationRequest $request, CvStorageService $cvStorage, ResumeStorageService $resumeStorage)
    {
        $data = $request->validated();
        $resume = null;

        if (!empty($data['resume_id'])) {
            // Scope the lookup before any file operations. Never accept paths from requests.
            $resume = $request->user()->resumes()->whereKey($data['resume_id'])->first();
            if (!$resume || !$resumeStorage->available($resume, $request->user())) {
                throw ValidationException::withMessages(['resume_id' => 'Select an available resume belonging to your account.']);
            }
            $path = $cvStorage->snapshot($resume->path, $job->id);
        } else {
            $path = $cvStorage->upload($request->file('cv'), $job->id);
        }

        try {
            // Storage happened before the lock. Recheck visibility at insertion
            // so publication closure/archive cannot race an accepted submission.
            DB::transaction(function () use ($job, $request, $resume, $data, $path) {
                $lockedJob = Job::query()->lockForUpdate()->findOrFail($job->id);
                $actor = User::findOrFail($request->user()->id);
                abort_unless($actor->hasVerifiedEmail(), 403);
                Gate::forUser($actor)->authorize('view', $lockedJob);
                $application = $lockedJob->jobApplications()->make(['expected_salary' => $data['expected_salary']]);
                $application->user()->associate($actor);
                $application->cv_path = $path;
                if ($resume) {
                    $application->resume()->associate($resume);
                }
                if (!$application->save()) {
                    throw new \RuntimeException('Application could not be saved.');
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            $cvStorage->cleanUp($path);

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
