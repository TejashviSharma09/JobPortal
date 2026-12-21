<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Job;
use Illuminate\Auth\Access\Response;

class JobPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function viewAnyEmployer(User $user) : bool {
        
        // return true;
        return null !== $user->employer;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(?User $user, job $job): bool
    {
        // return true;
        return !$job->trashed();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return null !== $user->employer;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, job $job): bool | Response 
    {
        if ($job->trashed() || $user->id !== $job->employer->user_id) return false; 

        /*
        if( $job->jobApplications()->count() > 0 ) {
            return Response::deny("Cannot edit jobs with active applications");
        }
        */
        $hasApplications = isset($job->job_applications_count)
            ? $job->job_applications_count > 0
            : $job->jobApplications()->exists();

        if ($hasApplications) {
            return Response::deny(
                'Cannot edit jobs with active applications'
            );
        }

        return true; 
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, job $job): bool
    {
        return !$job->trashed() && $user->id === $job->employer->user_id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, job $job): bool
    {
        // return $user->id === $job->employer->user_id;
        // Company-linked jobs require the later tenant authorization cutover.
        return $job->trashed()
            && $job->company_id === null
            && $user->id === $job->employer->user_id;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, job $job): bool
    {
        return $user->id === $job->employer->user_id;
    }

    public function apply(User $user, Job $job) : bool {
        return !$job->trashed() && !$job->hasUserApplied($user);
    }

    public function viewApplications(User $user, Job $job): bool
    {
        return $user->id === $job->employer->user_id;
    }
}
