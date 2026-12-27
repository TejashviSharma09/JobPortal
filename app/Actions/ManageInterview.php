<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Models\Interview;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\InterviewRecords;
use App\Services\InterviewSlot;
use App\Services\RecruitmentApplicationLocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageInterview
{
    public function __construct(
        private RecruitmentApplicationLocks $locks,
        private TransitionApplicationStatus $status,
    ) {}

    public function schedule(User $actor, JobApplication $application, InterviewSlot $slot, bool $checkOnly = false): void
    {
        $this->withApplication($actor, $application, function ($job, $application, $actor, $users) use ($slot, $checkOnly) {
            if (!in_array($application->status, [ApplicationStatus::Shortlisted, ApplicationStatus::InterviewScheduled], true)) {
                $this->invalid(__('Only shortlisted or interviewing applications can have an interview scheduled.'));
            }
            if ($application->interviews()->scheduled()->lockForUpdate()->first(['id'])) {
                $this->invalid(__('An interview is already scheduled. Reschedule or cancel it first.'));
            }
            $candidate = $users->get($application->user_id);
            $this->checkSlot($slot, $candidate, $actor);
            if ($checkOnly) {
                return;
            }

            $interview = $application->interviews()->make();
            InterviewRecords::write($interview, $actor, 'scheduled', $slot->attributes() + [
                'candidate_id' => $candidate->id, 'interviewer_id' => $actor->id,
                'status' => InterviewStatus::Scheduled,
            ]);
            if ($application->status === ApplicationStatus::Shortlisted) {
                $this->status->markInterviewScheduled($actor, $job, $application);
            }
        });
    }

    public function reschedule(User $actor, JobApplication $application, int $id, int $revision, InterviewSlot $slot, bool $checkOnly = false): void
    {
        $this->withApplication($actor, $application, function ($job, $application, $actor, $users) use ($id, $revision, $slot, $checkOnly) {
            $interview = $this->activeInterview($application, $id, $revision);
            // Keep the assigned interviewer. If they lost access, cancel and schedule a replacement.
            $interviewer = $users->get($interview->interviewer_id);
            Gate::forUser($interviewer)->authorize('transitionStatus', $application);
            $this->checkSlot($slot, $users->get($application->user_id), $interviewer, $interview->id);
            if (!$checkOnly) {
                InterviewRecords::write($interview, $actor, 'rescheduled', $slot->attributes());
            }
        }, $id);
    }

    public function cancel(User $actor, JobApplication $application, int $id, int $revision, string $reason): void
    {
        $this->withApplication($actor, $application, function ($job, $application, $actor) use ($id, $revision, $reason) {
            $interview = $this->activeInterview($application, $id, $revision);
            InterviewRecords::cancel($interview, $actor, $reason);
            // An interrupted round returns to shortlist; earlier completed rounds remain in history.
            $this->status->markInterviewCancelled($actor, $job, $application);
        }, $id);
    }

    public function complete(User $actor, JobApplication $application, int $id, int $revision, int $rating, string $feedback): void
    {
        $this->withApplication($actor, $application, function ($job, $application, $actor) use ($id, $revision, $rating, $feedback) {
            $interview = $this->activeInterview($application, $id, $revision);
            abort_unless((int) $interview->interviewer_id === (int) $actor->id, 403);
            if ($interview->ends_at->gt(now())) {
                $this->invalid(__('Feedback can be submitted after the interview ends.'));
            }
            InterviewRecords::write($interview, $actor, 'completed', [
                'status' => InterviewStatus::Completed, 'completed_at' => now(),
                'rating' => $rating, 'feedback' => $feedback, 'feedback_by' => $actor->id,
            ]);
        }, $id);
    }

    private function withApplication(User $actor, JobApplication $application, callable $operation, ?int $interviewId = null): void
    {
        $source = Job::withTrashed()->findOrFail($application->job_id);
        DB::transaction(function () use ($source, $application, $actor, $operation, $interviewId) {
            $job = $this->locks->job($source);
            $application = $this->locks->application($job, $application->id);
            // The application lock protects the immutable organizer ID.
            $interview = $interviewId ? $application->interviews()->whereKey($interviewId)->firstOrFail() : null;
            $ids = array_unique([$actor->id, $application->user_id, $interview?->interviewer_id ?? $actor->id]);
            // A user can be a candidate in one company and recruiter in another.
            // Lock each shared user in ascending order before checking any busy interval.
            $users = User::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $users->get($actor->id);
            abort_unless($actor, 403);
            Gate::forUser($actor)->authorize('reviewCandidate', $application);
            $operation($job, $application, $actor, $users);
        }, 3);
    }

    private function activeInterview(JobApplication $application, int $id, int $revision): Interview
    {
        $interview = $application->interviews()->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($application->status !== ApplicationStatus::InterviewScheduled
            || $interview->status !== InterviewStatus::Scheduled || $interview->revision !== $revision) {
            $this->invalid(__('The interview changed. Reload and try again.'));
        }

        return $interview;
    }

    private function checkSlot(InterviewSlot $slot, User $candidate, User $interviewer, ?int $exclude = null): void
    {
        $slot->validateFuture();
        if (!$candidate->hasVerifiedEmail() || !$interviewer->hasVerifiedEmail()) {
            $this->invalid(__('Both participants must have verified accounts.'));
        }
        $ids = [$candidate->id, $interviewer->id];
        // Half-open intervals: adjacent appointments are allowed. Current locking
        // reads avoid stale snapshots when waiting on another booking transaction.
        $busy = Interview::query()->scheduled()
            ->where('starts_at', '<', $slot->end)->where('ends_at', '>', $slot->start)
            ->when($exclude, fn ($query) => $query->where('id', '!=', $exclude))
            ->where(fn ($query) => $query->whereIn('candidate_id', $ids)->orWhereIn('interviewer_id', $ids))
            ->orderBy('id')->lockForUpdate()->first(['id']);
        if ($busy) {
            // No disclosure of another candidate's or tenant's schedule.
            $this->invalid(__('A participant is unavailable for this time. Choose another slot.'));
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['interview' => $message]);
    }
}
