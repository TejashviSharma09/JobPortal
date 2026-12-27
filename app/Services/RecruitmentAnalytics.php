<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationStatusHistory;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class RecruitmentAnalytics
{
    public const WINDOWS = [7, 30, 90];

    public function cohort(User $actor, Company $company, int $days = 30): array
    {
        Gate::forUser($actor)->authorize('viewRecruitment', $company);
        abort_unless(in_array($days, self::WINDOWS, true), 422);
        $asOf = now();
        $cohort = $company->jobApplications()
            ->whereBetween('job_applications.created_at', [$asOf->copy()->subDays($days), $asOf]);
        $submitted = (clone $cohort)->count();
        $reached = ApplicationStatusHistory::query()
            ->whereIn('job_application_id', (clone $cohort)->select('job_applications.id')->getQuery())
            ->where('occurred_at', '<=', $asOf)
            ->selectRaw('to_status, COUNT(DISTINCT job_application_id) AS total')
            ->groupBy('to_status')->pluck('total', 'to_status');
        $stages = [];
        foreach (ApplicationStatus::cases() as $status) {
            $stages[$status->value] = $status === ApplicationStatus::Applied
                ? $submitted : (int) ($reached[$status->value] ?? 0);
        }
        return [
            'days' => $days, 'submitted' => $submitted, 'reached' => $stages,
            'hire_rate' => $submitted ? round(100 * $stages[ApplicationStatus::Hired->value] / $submitted, 2) : null,
        ];
    }
}
