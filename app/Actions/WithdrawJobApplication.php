<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\CommittedEvents;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\InterviewRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class WithdrawJobApplication
{
    public function execute(User $actor, JobApplication $application): void
    {
        DB::transaction(function () use ($actor, $application) {
            // Keep the shared job -> application lock order, even for archived jobs.
            $job = Job::withTrashed()->lockForUpdate()->findOrFail($application->job_id);
            $application = JobApplication::query()->lockForUpdate()->findOrFail($application->id);
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('withdraw', $application);
            if ($application->status === ApplicationStatus::Withdrawn) {
                return; // repeat request is idempotent, no extra history
            }
            if (!$application->status->canWithdraw()) {
                throw ValidationException::withMessages(['status' => __('This application can no longer be withdrawn.')]);
            }

            InterviewRecords::cancelActive($application, $actor, 'Application withdrawn.');
            $previous = $application->status;
            $now = now();
            $application->status = ApplicationStatus::Withdrawn;
            $application->withdrawn_at = $now;
            if (!$application->saveOrFail()) {
                throw new RuntimeException('Unable to withdraw application.');
            }
            $history = $application->statusHistory()->make([
                'from_status' => $previous, 'to_status' => ApplicationStatus::Withdrawn,
                'source' => 'candidate', 'occurred_at' => $now,
            ]);
            $history->actor()->associate($actor);
            if (!$history->saveOrFail()) {
                throw new RuntimeException('Unable to record withdrawal.');
            }
            CommittedEvents::dispatch(new ApplicationStatusChanged(
                $application->id, $job->id, $job->company_id, $history->id,
                $previous->value, $application->status->value,
            ));
        }, 3);
    }
}