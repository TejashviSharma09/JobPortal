<?php

namespace App\Actions;

use App\Enums\JobStatus;
use App\Events\CommittedEvents;
use App\Events\JobClosed;
use App\Events\JobExpired;
use App\Events\JobPublished;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use App\Services\AuditTrail;

class JobLifecycle
{
    public function submit(User $actor, Job $job): Job
    {
        return DB::transaction(function () use ($actor, $job) {
            $job = $this->lockTenantJob($job);
            Gate::forUser(User::query()->lockForUpdate()->findOrFail($actor->id))->authorize('submitForApproval', $job);
            if (!in_array($job->status, [JobStatus::Draft, JobStatus::Rejected], true)) {
                $this->invalid(__('Only draft or rejected jobs can be submitted for approval.'));
            }
            $this->clearReview($job);
            $job->status = JobStatus::PendingApproval;
            $job->submitted_by = $actor->id;
            $job->submitted_at = now();
            $job->review_version = (string) Str::uuid();
            $this->save($job, $actor);

            return $job;
        }, 3);
    }

    // Owner/admin approval of submitted jobs, or direct publication of their
    // company's drafts (the privileged pre-Phase-6 workflow).
    public function publish(
        User $actor,
        Job $job,
        ?CarbonInterface $expiresAt,
        ?CarbonInterface $scheduledAt = null,
        ?string $reviewVersion = null,
    ): Job {
        return DB::transaction(function () use ($actor, $job, $expiresAt, $scheduledAt, $reviewVersion) {
            $job = $this->lockTenantJob($job);
            Gate::forUser(User::query()->lockForUpdate()->findOrFail($actor->id))->authorize('publish', $job);
            $now = now();

            if (!in_array($job->status, [JobStatus::Draft, JobStatus::PendingApproval], true)) {
                $this->invalid(__('Only draft or pending approval jobs can be published.'));
            }
            $this->checkReviewVersion($job, $reviewVersion);
            if ($scheduledAt && $scheduledAt->lte($now)) {
                throw ValidationException::withMessages(['scheduled_publish_at' => __('Publication must be scheduled in the future.')]);
            }
            if ($expiresAt && $expiresAt->lte($scheduledAt ?? $now)) {
                throw ValidationException::withMessages(['expires_at' => __('Expiry must be after publication.')]);
            }

            $job->reviewed_by = $actor->id;
            $job->reviewed_at = $now;
            $job->rejection_reason = null;
            $job->review_version = null;
            $job->closed_at = null;
            $job->expires_at = $expiresAt;
            $job->scheduled_publish_at = $scheduledAt;
            if ($scheduledAt) {
                $job->review_version = (string) Str::uuid();
                $job->status = JobStatus::Scheduled;
                $job->published_at = null;
                $this->save($job, $actor);
            } else {
                $this->makePublished($job, $now, $actor);
            }

            return $job;
        }, 3);
    }

    public function reject(User $actor, Job $job, string $reason, string $reviewVersion): Job
    {
        return DB::transaction(function () use ($actor, $job, $reason, $reviewVersion) {
            $job = $this->lockTenantJob($job);
            Gate::forUser(User::query()->lockForUpdate()->findOrFail($actor->id))->authorize('publish', $job);
            if ($job->status !== JobStatus::PendingApproval) {
                $this->invalid(__('Only pending jobs can be rejected.'));
            }
            $this->checkReviewVersion($job, $reviewVersion);
            $reason = trim($reason);
            if ($reason === '' || Str::length($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Provide a rejection reason of up to 500 characters.')]);
            }
            $job->status = JobStatus::Rejected;
            $job->reviewed_by = $actor->id;
            $job->reviewed_at = now();
            $job->rejection_reason = $reason;
            $job->review_version = null;
            $this->save($job, $actor);

            return $job;
        }, 3);
    }

    public function cancelReview(User $actor, Job $job, string $expectedStatus, ?string $reviewVersion): Job
    {
        return DB::transaction(function () use ($actor, $job, $expectedStatus, $reviewVersion) {
            $job = $this->lockTenantJob($job);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('submitForApproval', $job);
            if (!in_array($job->status, [JobStatus::PendingApproval, JobStatus::Scheduled], true)
                || $job->status->value !== $expectedStatus) {
                $this->invalid(__('The job is no longer in the expected review or scheduled state.'));
            }
            if ($job->status === JobStatus::Scheduled) {
                Gate::forUser($actor)->authorize('publish', $job);
                if ($job->effectiveStatus() !== JobStatus::Scheduled) {
                    $this->invalid(__('The scheduled job has already expired.'));
                }
            }
            $this->checkReviewVersion($job, $reviewVersion);
            $this->returnToDraft($job, $actor);

            return $job;
        }, 3);
    }

    // System-only transition. An approved, immutable scheduled job is never
    // public until the scheduler successfully persists publication.
    public function publishDue(int $jobId): bool
    {
        $candidate = Job::query()->tenantResolved()->find($jobId);
        if (!$candidate) {
            return false;
        }

        return DB::transaction(function () use ($candidate) {
            $job = $this->lockTenantJob($candidate, false);
            $now = now();
            if (!$job || $job->moderation_blocked_at || $job->status !== JobStatus::Scheduled
                || !$job->scheduled_publish_at || $job->scheduled_publish_at->gt($now)) {
                return false;
            }

            if ($job->expires_at && $job->expires_at->lte($now)) {
                $job->status = JobStatus::Expired;
                $job->review_version = null;
                $this->save($job);
                CommittedEvents::dispatch(new JobExpired($job->id, $job->company_id));

                return false;
            }

            // Company-first lock serializes this check with membership changes.
            $reviewer = $job->reviewed_by ? User::query()->lockForUpdate()->find($job->reviewed_by) : null;
            if (!$reviewer || !Gate::forUser($reviewer)->allows('publish', $job)) {
                // Invalidate stale approval. An active approver must review again.
                $job->status = JobStatus::PendingApproval;
                $job->submitted_by ??= $job->reviewed_by;
                $job->submitted_at ??= $job->reviewed_at ?? $now;
                $job->reviewed_by = null;
                $job->reviewed_at = null;
                $job->review_version = (string) Str::uuid();
                $job->scheduled_publish_at = null;
                $job->expires_at = null;
                $this->save($job);

                return false;
            }

            $this->makePublished($job, $now);

            return true;
        }, 3);
    }

    public function close(User $actor, Job $job): Job
    {
        return DB::transaction(function () use ($actor, $job) {
            $job = $this->lockTenantJob($job);
            Gate::forUser(User::query()->lockForUpdate()->findOrFail($actor->id))->authorize('close', $job);
            $now = now();

            if ($job->effectiveStatus($now) !== JobStatus::Published) {
                $this->invalid(__('Only active published jobs can be closed.'));
            }

            $job->status = JobStatus::Closed;
            $job->closed_at = $now;
            $this->save($job, $actor);
            CommittedEvents::dispatch(new JobClosed($job->id, $job->company_id, 'manual'));

            return $job;
        });
    }

    public function expire(int $jobId): bool
    {
        $candidate = Job::find($jobId);
        if (!$candidate) {
            return false;
        }
        return DB::transaction(function () use ($candidate) {
            if ($candidate->company_id) {
                Company::query()->lockForUpdate()->find($candidate->company_id);
            }
            $job = Job::query()->where('company_id', $candidate->company_id)->lockForUpdate()->find($candidate->id);
            if (!$job || $job->status !== JobStatus::Published || $job->effectiveStatus(now()) !== JobStatus::Expired) {
                return false;
            }
            $job->status = JobStatus::Expired;
            $this->save($job);
            CommittedEvents::dispatch(new JobExpired($job->id, $job->company_id));

            return true;
        }, 3);
    }

    // Caller already holds job lock and authorization. Archive revokes pending
    // review and scheduled publication; restore never puts a job online.
    public function retirePublicationForArchive(Job $job, CarbonInterface $at, ?User $actor = null): void
    {
        if (in_array($job->status, [JobStatus::PendingApproval, JobStatus::Scheduled], true)) {
            $this->returnToDraft($job, $actor);
            return;
        }
        if ($job->status !== JobStatus::Published) {
            return;
        }
        if ($job->effectiveStatus($at) === JobStatus::Expired) {
            $job->status = JobStatus::Expired;
        } else {
            $job->status = JobStatus::Closed;
            $job->closed_at = $at;
        }
        $this->save($job, $actor);
        if ($job->status === JobStatus::Closed) {
            CommittedEvents::dispatch(new JobClosed($job->id, $job->company_id, 'archive'));
        }
    }

    private function lockTenantJob(Job $job, bool $fail = true): ?Job
    {
        // Company before job, consistent with membership mutations.
        if (!$job->company_id || !Company::query()->lockForUpdate()->find($job->company_id)) {
            abort_if($fail, 403);
            return null;
        }
        $locked = Job::query()->whereKey($job->id)->where('company_id', $job->company_id)
            ->tenantResolved()->lockForUpdate()->first();
        abort_if($fail && !$locked, 403);

        return $locked;
    }

    private function makePublished(Job $job, CarbonInterface $now, ?User $actor = null): void
    {
        $job->status = JobStatus::Published;
        $job->review_version = null;
        $job->published_at = $now;
        $job->closed_at = null;
        $this->save($job, $actor);
        CommittedEvents::dispatch(new JobPublished($job->id, $job->company_id));
    }

    private function checkReviewVersion(Job $job, ?string $version): void
    {
        // Draft direct-publish is backwards compatible. A pending review must
        // name its specific submission; stale forms cannot approve a new draft.
        if (in_array($job->status, [JobStatus::PendingApproval, JobStatus::Scheduled], true)
            && (!$version || !$job->review_version || !hash_equals($job->review_version, $version))) {
            $this->invalid(__('This review is stale. Reload the job and review the current submission.'));
        }
        if ($job->status === JobStatus::Draft && $version !== null) {
            $this->invalid(__('This review is no longer pending.'));
        }
    }

    private function returnToDraft(Job $job, ?User $actor = null): void
    {
        $this->clearReview($job);
        $job->status = JobStatus::Draft;
        $this->save($job, $actor);
    }

    private function clearReview(Job $job): void
    {
        foreach (['submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_version',
            'rejection_reason', 'scheduled_publish_at', 'published_at', 'expires_at', 'closed_at'] as $field) {
            $job->{$field} = null;
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }

    private function save(Job $job, ?User $actor = null): void
    {
        $previous = $job->getRawOriginal('status');
        if (!$job->saveOrFail()) {
            throw new RuntimeException('Unable to persist the job lifecycle transition.');
        }
        if ($job->wasChanged('status') && $job->company_id && Job::withTrashed()->tenantResolved()->whereKey($job->id)->exists()) {
            AuditTrail::record($actor, $job->company_id, 'job.status_changed', 'job', $job->id,
                ['from' => $previous, 'to' => $job->status->value]);
        }
    }
}
