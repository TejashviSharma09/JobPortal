<?php

namespace App\Actions;

use App\Models\ApplicationEvaluation;
use App\Models\ApplicationNote;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\RecruitmentApplicationLocks;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ReviewJobApplication
{
    public function __construct(private RecruitmentApplicationLocks $locks) {}

    public function note(User $actor, JobApplication $application, string $body): ApplicationNote
    {
        return $this->withApplication($actor, $application, function (User $actor, JobApplication $application, Job $job) use ($body) {
            // Append-only notes preserve the original author and content.
            $note = $application->recruiterNotes()->make();
            $note->forceFill(['author_id' => $actor->id, 'body' => $body]);
            if (!$note->saveOrFail()) {
                throw new RuntimeException('Unable to save recruiter note.');
            }

            \App\Services\AuditTrail::record($actor, $job->company_id, 'application.note_added', 'application', $application->id, ['note_id' => $note->id]);
            return $note;
        });
    }

    public function evaluate(User $actor, JobApplication $application, array $data): ApplicationEvaluation
    {
        return $this->withApplication($actor, $application, function (User $actor, JobApplication $application, Job $job) use ($data) {
            // Only the authenticated reviewer's scorecard may be created/edited.
            $evaluation = $application->evaluations()->where('reviewer_id', $actor->id)->lockForUpdate()->first();
            $revision = $evaluation?->revision ?? 0;
            if ((int) $data['revision'] !== $revision) {
                throw ValidationException::withMessages(['revision' => __('Your evaluation changed. Reload the application and try again.')]);
            }

            $evaluation ??= $application->evaluations()->make();
            $evaluation->forceFill(Arr::only($data, [
                'technical_score', 'experience_score', 'communication_score', 'recommendation', 'summary',
            ]) + ['reviewer_id' => $actor->id, 'revision' => $revision + 1]);
            if (!$evaluation->saveOrFail()) {
                throw new RuntimeException('Unable to save candidate evaluation.');
            }

            \App\Services\AuditTrail::record($actor, $job->company_id, 'application.evaluated', 'application', $application->id, ['evaluation_id' => $evaluation->id, 'revision' => $revision + 1]);
            return $evaluation;
        });
    }

    private function withApplication(User $actor, JobApplication $application, callable $operation): mixed
    {
        $source = Job::withTrashed()->findOrFail($application->job_id);

        return DB::transaction(function () use ($actor, $application, $source, $operation) {
            $job = $this->locks->job($source);
            $application = $this->locks->application($job, $application->id);
            $actor = $this->locks->actor($actor);
            // Recheck against locked records, including withdrawal/terminal state.
            Gate::forUser($actor)->authorize('reviewCandidate', $application);

            return $operation($actor, $application, $job);
        }, 3);
    }
}
