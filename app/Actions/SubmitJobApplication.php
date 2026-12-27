<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationSubmitted;
use App\Events\CommittedEvents;
use App\Exceptions\DuplicateApplicationException;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CvStorageService;
use App\Services\ResumeStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SubmitJobApplication
{
    public function __construct(private CvStorageService $cvs, private ResumeStorageService $resumes)
    {
    }

    public function execute(User $actor, Job $job, array $data, ?UploadedFile $file): JobApplication
    {
        Gate::forUser($actor)->authorize('submitApplication', $job);
        if ($job->hasUserApplied($actor)) {
            throw new DuplicateApplicationException(__('You have already applied for this job.'));
        }

        $resume = null;
        if (!empty($data['resume_id'])) {
            $resume = $actor->resumes()->whereKey($data['resume_id'])->first();
            if (!$resume || !$this->resumes->available($resume, $actor)) {
                throw ValidationException::withMessages(['resume_id' => __('Select an available resume belonging to your account.')]);
            }
            $path = $this->cvs->snapshot($resume->path, $job->id);
        } else {
            if (!$file) {
                throw ValidationException::withMessages(['cv' => __('A CV is required.')]);
            }
            $path = $this->cvs->upload($file, $job->id);
        }

        try {
            return DB::transaction(function () use ($actor, $job, $data, $resume, $path) {
                // Lock order: job first, then any application row. Closure,
                // archive and updates lock the same job. No storage I/O here.
                $job = Job::query()->lockForUpdate()->findOrFail($job->id);
                $actor = User::findOrFail($actor->id);
                Gate::forUser($actor)->authorize('submitApplication', $job);
                if ($job->hasUserApplied($actor)) {
                    throw new DuplicateApplicationException(__('You have already applied for this job.'));
                }
                if ($resume && !$actor->resumes()->whereKey($resume->id)
                    ->where('resumes.disk', 'private')->where('resumes.path', $resume->path)->exists()) {
                    throw ValidationException::withMessages(['resume_id' => __('The saved resume is no longer available.')]);
                }

                $application = $job->jobApplications()->make(['expected_salary' => $data['expected_salary']]);
                $application->user()->associate($actor);
                $application->cv_path = $path;
                $application->status = ApplicationStatus::Applied;
                if ($resume) {
                    $application->resume()->associate($resume);
                }
                if (!empty($data['expected_salary_currency']) && !empty($data['expected_salary_period'])) {
                    $application->expected_salary_amount = $data['expected_salary'];
                    $application->expected_salary_currency = strtoupper($data['expected_salary_currency']);
                    $application->expected_salary_period = $data['expected_salary_period'];
                }
                if (!$application->saveOrFail()) {
                    throw new RuntimeException('Application could not be saved.');
                }

                $history = $application->statusHistory()->make([
                    'from_status' => null, 'to_status' => ApplicationStatus::Applied,
                    'source' => 'candidate', 'occurred_at' => now(),
                ]);
                $history->actor()->associate($actor);
                if (!$history->saveOrFail()) {
                    throw new RuntimeException('Application history could not be saved.');
                }
                $this->cvs->claim($path);
                // Register only after history and CV ownership are persisted.
                CommittedEvents::dispatch(new ApplicationSubmitted(
                    $application->id, $job->id, $job->company_id, $history->id,
                ));

                return $application;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->cvs->cleanUp($path);
            // Only classify the conflict as a duplicate if the pair exists.
            if ($job->jobApplications()->useWritePdo()->where('user_id', $actor->id)->exists()) {
                throw new DuplicateApplicationException(__('You have already applied for this job.'), 0, $exception);
            }
            throw $exception;
        } catch (Throwable $exception) {
            $this->cvs->cleanUp($path);
            throw $exception;
        }
    }
}