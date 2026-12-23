<?php

namespace App\Policies;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function viewRecruitment(User $user, Company $company): bool
    {
        return $this->hasActiveRole($user, $company, MembershipRole::recruitingValues());
    }

    // Authorization boundaries for later membership management workflows.
    public function manageRecruiters(User $user, Company $company): bool
    {
        return $this->hasActiveRole($user, $company, [MembershipRole::Owner->value, MembershipRole::Admin->value]);
    }

    public function manageOwnership(User $user, Company $company): bool
    {
        return $this->hasActiveRole($user, $company, [MembershipRole::Owner->value]);
    }

    private function hasActiveRole(User $user, Company $company, array $roles): bool
    {
        return $user->hasVerifiedEmail() && $company->memberships()
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->whereIn('role', $roles); 
    }
    
}