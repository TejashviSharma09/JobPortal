<?php

namespace App\Policies;

use App\Models\Company;
use App\Enums\JobStatus;
use App\Models\User;
use App\Models\Job;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class JobPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function viewAnyEmployer(User $user): bool
    {
        return $user->hasVerifiedEmail() && $user->activeRecruitingCompanies()->exists();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(?User $user, job $job): bool
    {
        // return true;
        return !$job->trashed() && Job::publiclyVisible()->whereKey($job->id)->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, Company $company): bool
    {
        return Gate::forUser($user)->allows('viewRecruitment', $company);
    }

    private function recruits(User $user, Job $job): bool {
        return $user->hasVerifiedEmail()
            && Job::withTrashed()->tenantResolved()->whereKey($job->id)
                ->whereHas('company.memberships', fn ($membership) =>
                    $membership->recruiting()->where('user_id', $user->id))->exists();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, job $job): bool | Response 
    {
        if ($job->trashed() || $job->moderation_blocked_at || !$this->recruits($user, $job)) {
            return false;
        }
        // Freeze content during review and scheduling; recruiters cannot bypass
        // approval by editing an already-published job.
        if (!in_array($job->status, [JobStatus::Draft, JobStatus::Rejected], true)
            && !($job->status === JobStatus::Published && $this->publish($user, $job))) {
            return Response::deny(__('This job cannot be edited in its current lifecycle state.'));
        }

        return $job->jobApplications()->exists()
        ? Response::deny(__('Cannot edit jobs with active applications'))
        : true;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, job $job): bool
    {
        return !$job->trashed() && $this->recruits($user, $job);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, job $job): bool
    {
        return $job->trashed() && $this->recruits($user, $job); 
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, job $job): bool
    {
        return false;
    }

    public function apply(User $user, Job $job) : bool {
        return $this->submitApplication($user, $job) && !$job->hasUserApplied($user);
    }

    // POST authorization deliberately separates eligibility from duplicates,
    // so the action can return a friendly duplicate response.
    public function submitApplication(User $user, Job $job): bool
    {
        return $user->hasVerifiedEmail() && $this->view($user, $job);
    }

    public function submitForApproval(User $user, Job $job): bool
    {
        return !$job->trashed() && !$job->moderation_blocked_at && $this->recruits($user, $job);
    }

    public function publish(User $user, Job $job): bool
    {
        if (!$this->submitForApproval($user, $job)) {
            return false;
        }
        $company = $job->company()->first();

        return $company && Gate::forUser($user)->allows('manageRecruiters', $company);
    }

    public function duplicate(User $user, Job $job): bool
    {
        return !$job->moderation_blocked_at && $this->recruits($user, $job);
    }

    public function close(User $user, Job $job): bool
    {
        return !$job->trashed() && $this->recruits($user, $job);
    }

    public function viewApplications(User $user, Job $job): bool
    {
        return $this->recruits($user, $job);
    }
}
