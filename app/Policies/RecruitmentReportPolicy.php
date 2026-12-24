<?php

namespace App\Policies;

use App\Models\RecruitmentReport;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class RecruitmentReportPolicy
{
    public function view(User $user, RecruitmentReport $report): bool
    {
        if ((int) $report->requested_by !== (int) $user->id) {
            return false;
        }
        $company = $report->company()->first();
        return $company !== null && Gate::forUser($user)->allows('viewRecruitment', $company);
    }
}
