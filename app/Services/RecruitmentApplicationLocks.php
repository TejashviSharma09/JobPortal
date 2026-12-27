<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class RecruitmentApplicationLocks
{
    // Call only inside a transaction; the source is loaded before entering it.
    // Company first serializes recruiter permission changes, then the existing
    // job -> application order is shared with withdrawal/archive/submission.
    public function job(Job $source): Job
    {
        abort_unless($source->company_id && Company::query()->lockForUpdate()->find($source->company_id), 403);

        return Job::withTrashed()->whereKey($source->id)
            ->where('company_id', $source->company_id)->lockForUpdate()->firstOrFail();
    }

    public function application(Job $job, int $applicationId): JobApplication
    {
        return $job->jobApplications()->lockForUpdate()->findOrFail($applicationId);
    }

    public function actor(User $actor): User
    {
        return User::query()->lockForUpdate()->findOrFail($actor->id);
    }

    public function authorizeJob(User $actor, Job $job): void
    {
        Gate::forUser($actor)->authorize('viewApplications', $job);
        abort_if($job->trashed(), 403);
    }
}
