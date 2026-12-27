<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Services\InterviewRecords;
use App\Events\ApplicationStatusChanged;
use App\Events\CommittedEvents;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\RecruitmentApplicationLocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TransitionApplicationStatus
{
    public function __construct(private RecruitmentApplicationLocks $locks) {}

    public function execute(User $actor, JobApplication $application, ApplicationStatus $expected, ApplicationStatus $target): void
    {
        $source = Job::withTrashed()->findOrFail($application->job_id);
        DB::transaction(function () use ($actor, $source, $application, $expected, $target) {
            $job = $this->locks->job($source);
            $application = $this->locks->application($job, $application->id);
            $actor = $this->locks->actor($actor);
            Gate::forUser($actor)->authorize('transitionStatus', $application);
            $this->validate($application, $expected, $target);
            $this->persist($actor, $job, $application, $target);
        }, 3);
    }

    /** @param array<int|string, ApplicationStatus> $expectedById */
    public function bulk(User $actor, Job $source, array $expectedById, ApplicationStatus $target): int
    {
        if (!in_array($target, ApplicationStatus::bulkTargets(), true)
            || count($expectedById) < 1 || count($expectedById) > 50) {
            throw ValidationException::withMessages(['applications' => __('Select 1–50 applications and a supported bulk triage status.')]);
        }
        foreach ($expectedById as $id => $expected) {
            if (!ctype_digit((string) $id) || (int) $id < 1 || (string) (int) $id !== (string) $id
                || !($expected instanceof ApplicationStatus)) {
                throw ValidationException::withMessages(['applications' => __('Invalid application selection.')]);
            }
        }

        return DB::transaction(function () use ($actor, $source, $expectedById, $target) {
            $job = $this->locks->job($source);
            $applications = $job->jobApplications()->whereKey(array_keys($expectedById))
                ->orderBy('id')->lockForUpdate()->get();
            $actor = $this->locks->actor($actor);
            $this->locks->authorizeJob($actor, $job);

            // IDs from any other job/company are rejected without revealing records.
            if ($applications->count() !== count($expectedById)) {
                throw ValidationException::withMessages(['applications' => __('Some selected applications do not belong to this job.')]);
            }
            foreach ($applications as $application) {
                // Authorized job and locked company already checked; still exclude
                // candidates acting on their own application.
                abort_if((int) $application->user_id === (int) $actor->id, 403);
                $this->validate($application, $expectedById[$application->id], $target);
            }
            foreach ($applications as $application) {
                $this->persist($actor, $job, $application, $target);
            }

            return $applications->count();
        }, 3);
    }

    private function validate(JobApplication $application, ApplicationStatus $expected, ApplicationStatus $target): void
    {
        if ($application->status !== $expected) {
            throw ValidationException::withMessages(['status' => __('Application status changed. Reload the page and try again.')]);
        }
        if ($target === ApplicationStatus::InterviewScheduled) {
            throw ValidationException::withMessages(['status' => __('Schedule an appointment from the interview page.')]);
        }
        if ($target === ApplicationStatus::OfferExtended && (
            $application->interviews()->scheduled()->lockForUpdate()->first(['id'])
            || !$application->interviews()->where('status', InterviewStatus::Completed->value)->lockForUpdate()->first(['id'])
        )) {
            throw ValidationException::withMessages(['status' => __('Complete an interview with feedback before extending an offer.')]);
        }
        if (!in_array($target, $application->status->recruiterTransitions(), true)) {
            throw ValidationException::withMessages(['status' => __('This status transition is not allowed.')]);
        }
    }

    // Only called by ManageInterview with the job/application locks held.
    public function markInterviewScheduled(User $actor, Job $job, JobApplication $application): void
    {
        if ($application->status !== ApplicationStatus::Shortlisted
            || !$application->interviews()->scheduled()->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['status' => __('A shortlisted application requires a scheduled interview.')]);
        }
        $this->persist($actor, $job, $application, ApplicationStatus::InterviewScheduled);
    }

    public function markInterviewCancelled(User $actor, Job $job, JobApplication $application): void
    {
        if ($application->status !== ApplicationStatus::InterviewScheduled
            || $application->interviews()->scheduled()->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['status' => __('The active interview must be cancelled first.')]);
        }
        $this->persist($actor, $job, $application, ApplicationStatus::Shortlisted);
    }

    private function persist(User $actor, Job $job, JobApplication $application, ApplicationStatus $target): void
    {
        if ($target === ApplicationStatus::Rejected) {
            InterviewRecords::cancelActive($application, $actor, 'Application rejected.');
        }
        $previous = $application->status;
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
            $previous->value, $target->value,
        ));
    }
}
