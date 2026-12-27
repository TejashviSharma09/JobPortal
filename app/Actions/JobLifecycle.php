<?php

namespace App\Actions;

use App\Enums\JobStatus;
use App\Events\CommittedEvents;
use App\Events\JobClosed;
use App\Events\JobExpired;
use App\Events\JobPublished;
use App\Models\Job;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class JobLifecycle
{
    public function publish(User $actor, Job $job, ?CarbonInterface $expiresAt): Job
    {
        return DB::transaction(function () use ($actor, $job, $expiresAt) {
            // The same job row is locked by close, archive, restore and submission.
            $job = Job::query()->lockForUpdate()->findOrFail($job->id);
            Gate::forUser(User::findOrFail($actor->id))->authorize('publish', $job);
            $now = now();

            if ($job->status !== JobStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Only draft jobs can be published.']);
            }
            if ($expiresAt && $expiresAt->lte($now)) {
                throw ValidationException::withMessages(['expires_at' => 'Expiry must be in the future.']);
            }

            $job->status = JobStatus::Published;
            $job->published_at = $now;
            $job->closed_at = null;
            $job->expires_at = $expiresAt;
            $this->save($job);
            CommittedEvents::dispatch(new JobPublished($job->id, $job->company_id));

            return $job;
        });
    }

    public function close(User $actor, Job $job): Job
    {
        return DB::transaction(function () use ($actor, $job) {
            $job = Job::query()->lockForUpdate()->findOrFail($job->id);
            Gate::forUser(User::findOrFail($actor->id))->authorize('close', $job);
            $now = now();

            if ($job->effectiveStatus($now) !== JobStatus::Published) {
                throw ValidationException::withMessages(['status' => 'Only active published jobs can be closed.']);
            }

            $job->status = JobStatus::Closed;
            $job->closed_at = $now;
            $this->save($job);
            CommittedEvents::dispatch(new JobClosed($job->id, $job->company_id, 'manual'));

            return $job;
        });
    }

    // System-only transition; callers never submit an actor or arbitrary state.
    public function expire(int $jobId): bool
    {
        return DB::transaction(function () use ($jobId) {
            $job = Job::query()->lockForUpdate()->find($jobId);
            if (!$job || $job->status !== JobStatus::Published || $job->effectiveStatus(now()) !== JobStatus::Expired) {
                return false;
            }
            $job->status = JobStatus::Expired;
            $this->save($job);
            CommittedEvents::dispatch(new JobExpired($job->id, $job->company_id));

            return true;
        }, 3);
    }

    // Caller must already have the job lock and authorization. Restoring an
    // archived listing must never silently put a former publication online.
    public function retirePublicationForArchive(Job $job, CarbonInterface $at): void
    {
        if ($job->status !== JobStatus::Published) {
            return;
        }

        if ($job->effectiveStatus($at) === JobStatus::Expired) {
            $job->status = JobStatus::Expired;
        } else {
            $job->status = JobStatus::Closed;
            $job->closed_at = $at;
        }
        $this->save($job);
        if ($job->status === JobStatus::Closed) {
            CommittedEvents::dispatch(new JobClosed($job->id, $job->company_id, 'archive'));
        }
    }

    private function save(Job $job): void
    {
        if (!$job->saveOrFail()) {
            throw new RuntimeException('Unable to persist the job lifecycle transition.');
        }
    }
}