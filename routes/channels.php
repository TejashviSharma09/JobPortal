<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

Broadcast::channel('users.{userId}.applications', fn (User $user, string $userId) =>
    $user->hasVerifiedEmail() && (string) $user->id === $userId);

Broadcast::channel('companies.{companyId}.recruitment', function (User $user, string $companyId) {
    $company = ctype_digit($companyId) ? Company::find((int) $companyId) : null;

    return $company && Gate::forUser($user)->allows('viewRecruitment', $company);
});

Broadcast::channel('companies.{companyId}.presence', function (User $user, string $companyId) {
    $company = ctype_digit($companyId) ? Company::find((int) $companyId) : null;
    // Presence protocol includes the member's user identifier. No name, email or candidate data.
    return $company && Gate::forUser($user)->allows('viewRecruitment', $company)
        ? ['id' => (string) $user->id, 'role' => 'recruitment member'] : false;
});
