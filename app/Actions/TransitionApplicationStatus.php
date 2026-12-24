<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\CommittedEvents;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TransitionApplicationStatus
{
    public function execute(User $actor, JobApplication $application, ApplicationStatus $expected, ApplicationStatus $target): void
    {
        DB::transaction(function () use ($actor, $application, $expected, $target) {
            // Same lock order as submission, withdrawal and job lifecycle operations.
            $job = Job::withTrashed()->lockForUpdate()->findOrFail($application->job_id);
            $application = $job->jobApplications()->lockForUpdate()->findOrFail($application->id);
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('transitionStatus', $application);

            $previous = $application->status;
            if ($previous !== $expected) {
                throw ValidationException::withMessages(['status' => 'Application status changed. Reload the page and try again.']);
            }
            if (!in_array($target, $previous->recruiterTransitions(), true)) {
                throw ValidationException::withMessages(['status' => 'This status transition is not allowed.']);
            }

            $application->status = $target;
            if (!$application->saveOrFail()) {
                throw new RuntimeException('Unable to update application.');
            }

            $history = $application->statusHistory()->make([
                'from_status' => $previous,
                'to_status' => $target,
                'source' => 'recruiter',
                'occurred_at' => now(),
            ]);
            $history->actor()->associate($actor);
            if (!$history->saveOrFail()) {
                throw new RuntimeException('Unable to record application status.');
            }
            CommittedEvents::dispatch(new ApplicationStatusChanged(
                $application->id, $job->id, $job->company_id, $history->id,
                $previous->value, $application->status->value,
            ));
        });
    }
}
