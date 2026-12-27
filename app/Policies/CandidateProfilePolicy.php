<?php

namespace App\Policies;

use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class CandidateProfilePolicy
{
    public function viewForRecruitment(User $user, CandidateProfile $profile, Company $company): bool
    {
        return Gate::forUser($user)->allows('viewRecruitment', $company)
            && CandidateProfile::discoverable()->whereKey($profile->id)->exists();
    }
}
