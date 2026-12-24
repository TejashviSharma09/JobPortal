<?php

namespace App\Policies;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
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

    public function update(User $user, Company $company): bool
    {
        return $this->manageRecruiters($user, $company);
    }

    // Owners can administer admins; admins can administer ordinary members.
    // Ownership transfer and owner mutation are deliberately not offered.
    public function assignRole(User $user, Company $company, MembershipRole $role): bool
    {
        return match ($role) {
            MembershipRole::Owner => false,
            MembershipRole::Admin => $this->manageOwnership($user, $company),
            MembershipRole::Recruiter, MembershipRole::Viewer => $this->manageRecruiters($user, $company),
        };
    }

    public function manageMember(User $user, Company $company, CompanyMembership $member): bool
    {
        return (int) $member->company_id === (int) $company->id
            && (int) $member->user_id !== (int) $user->id
            && $this->assignRole($user, $company, $member->role);
    }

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
            ->whereIn('role', $roles)->exists(); 
    }
    
}