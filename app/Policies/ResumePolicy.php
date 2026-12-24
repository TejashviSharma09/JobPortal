<?php

namespace App\Policies;

use App\Models\Resume;
use App\Models\User;

class ResumePolicy
{
    public function view(User $user, Resume $resume): bool
    {
        return $user->hasVerifiedEmail()
            && $resume->candidateProfile()->where('user_id', $user->id)->exists();
    }
}