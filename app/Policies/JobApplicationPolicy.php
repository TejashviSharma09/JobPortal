<?php

namespace App\Policies;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class JobApplicationPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, JobApplication $jobApplication): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, JobApplication $jobApplication): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, JobApplication $jobApplication): bool
    {
        return false;
    }

    public function viewHistory(User $user, JobApplication $jobApplication): bool
    {
        return $user->hasVerifiedEmail() && (int) $user->id === (int) $jobApplication->user_id;
    }

    // Internal recruitment material is never available to the applicant,
    // even if they also have a recruiting membership in this company.
    public function viewRecruitmentDetails(User $user, JobApplication $jobApplication): bool
    {
        return $user->hasVerifiedEmail() && (int) $user->id !== (int) $jobApplication->user_id
            && $jobApplication->job()->tenantResolved()
                ->whereHas('company.memberships', fn ($membership) =>
                    $membership->recruiting()->where('user_id', $user->id))->exists();
    }

    public function transitionStatus(User $user, JobApplication $jobApplication): bool
    {
        return $user->hasVerifiedEmail() && (int) $user->id !== (int) $jobApplication->user_id
            && $jobApplication->job()->tenantResolved()
                ->whereNull('job_listings.deleted_at')
                ->whereHas('company.memberships', fn ($membership) =>
                    $membership->recruiting()->where('user_id', $user->id))->exists();
    }

    public function reviewCandidate(User $user, JobApplication $jobApplication): bool
    {
        return !$jobApplication->status->isTerminal() && $this->transitionStatus($user, $jobApplication);
    }

    public function withdraw(User $user, JobApplication $jobApplication): bool
    {
        return $user->hasVerifiedEmail() && (int) $user->id === (int) $jobApplication->user_id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, JobApplication $jobApplication): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, JobApplication $jobApplication): bool
    {
        return false;
    }

    public function downloadCv(User $user, JobApplication $jobApplication): bool
    {
        return $user->hasVerifiedEmail()
            && $jobApplication->status !== ApplicationStatus::Withdrawn
            && filled($jobApplication->cv_path)
            && $jobApplication->job()->tenantResolved()
                ->whereHas('company.memberships', fn ($membership) =>
                    $membership->recruiting()->where('user_id', $user->id))->exists();
    }
}
