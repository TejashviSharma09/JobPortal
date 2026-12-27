<?php

namespace App\Actions;

use App\Events\CommittedEvents;
use App\Events\JobModerationChanged;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobReport;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ModeratePlatform
{
    public function report(User $actor, Job $source, string $reason, ?string $details): void
    {
        DB::transaction(function () use ($actor, $source, $reason, $details) {
            $job = $this->lockJob($source);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->hasVerifiedEmail() && Job::publiclyVisible()->whereKey($job->id)->exists(), 404);
            if (!in_array($reason, JobReport::REASONS, true)) {
                $this->invalid(__('Choose a valid report reason.'));
            }
            if (JobReport::where('job_id', $job->id)->where('reporter_id', $actor->id)->exists()) {
                $this->invalid(__('You have already reported this job.'));
            }
            $report = JobReport::forceCreate([
                'job_id' => $job->id, 'reporter_id' => $actor->id, 'reason' => $reason,
                'details' => $details, 'status' => 'open',
            ]);
            AuditTrail::record($actor, $job->company_id, 'job.reported', 'job_report', $report->id, [], 'platform');
        }, 3);
    }

    public function verify(User $actor, Company $source, bool $verified, int $revision): void
    {
        DB::transaction(function () use ($actor, $source, $verified, $revision) {
            $company = Company::query()->lockForUpdate()->findOrFail($source->id);
            $actor = $this->operator($actor);
            if ($company->verification_revision !== $revision || ($company->verified_at !== null) === $verified) {
                $this->invalid(__('Verification state changed. Reload the company.'));
            }
            $this->save($company->forceFill([
                'verified_at' => $verified ? now() : null, 'verified_by' => $verified ? $actor->id : null,
                'verification_revision' => $revision + 1,
                'google_place_id' => $verified ? $company->google_place_id : null,
            ]));
            AuditTrail::record($actor, $company->id, $verified ? 'company.verified' : 'company.verification_revoked', 'company', $company->id);
        }, 3);
    }

    public function hold(User $actor, Job $source, bool $blocked, int $revision, string $reason): void
    {
        DB::transaction(function () use ($actor, $source, $blocked, $revision, $reason) {
            $job = $this->lockJob($source);
            $actor = $this->operator($actor);
            if ($job->moderation_revision !== $revision || ($job->moderation_blocked_at !== null) === $blocked) {
                $this->invalid(__('Moderation state changed. Reload the job.'));
            }
            $this->save($job->forceFill([
                'moderation_blocked_at' => $blocked ? now() : null, 'moderated_by' => $actor->id,
                'moderation_reason' => $reason, 'moderation_revision' => $revision + 1,
            ]));
            AuditTrail::record($actor, $job->company_id, $blocked ? 'job.moderation_held' : 'job.moderation_released', 'job', $job->id, ['reason' => $reason], 'platform');
            if ($job->company_id && Job::withTrashed()->tenantResolved()->whereKey($job->id)->exists()) {
                AuditTrail::record(null, $job->company_id, $blocked ? 'job.visibility_held' : 'job.visibility_released', 'job', $job->id);
            }
            CommittedEvents::dispatch(new JobModerationChanged($job->id, $job->company_id));
        }, 3);
    }

    public function resolve(User $actor, JobReport $source, string $status, string $resolution): void
    {
        DB::transaction(function () use ($actor, $source, $status, $resolution) {
            $job = $this->lockJob(Job::withTrashed()->findOrFail($source->job_id));
            $actor = $this->operator($actor);
            $report = JobReport::where('job_id', $job->id)->lockForUpdate()->findOrFail($source->id);
            if ($report->status !== 'open' || !in_array($status, ['resolved', 'dismissed'], true)) {
                $this->invalid(__('This report has already been decided.'));
            }
            $this->save($report->forceFill([
                'status' => $status, 'resolved_at' => now(), 'resolved_by' => $actor->id, 'resolution' => $resolution,
            ]));
            AuditTrail::record($actor, $job->company_id, 'job_report.'.$status, 'job_report', $report->id, [], 'platform');
        }, 3);
    }

    private function lockJob(Job $source): Job
    {
        if ($source->company_id) {
            Company::query()->lockForUpdate()->findOrFail($source->company_id);
        }
        return Job::withTrashed()->where('company_id', $source->company_id)->lockForUpdate()->findOrFail($source->id);
    }

    private function operator(User $actor): User
    {
        $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
        Gate::forUser($actor)->authorize('access-platform-admin');
        return $actor;
    }

    private function save(\Illuminate\Database\Eloquent\Model $model): void
    {
        if (!$model->saveOrFail()) {
            throw new RuntimeException('Could not persist moderation decision.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['moderation' => $message]);
    }
}
