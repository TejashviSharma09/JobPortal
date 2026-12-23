<?php

namespace App\Policies;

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
        // return $company->activeRecruiters()
        //     ->whereKey($user->getKey())
        return $company->memberships()
            ->recruiting()
            ->where('user_id', $user->getKey())
            ->exists();
    }
}