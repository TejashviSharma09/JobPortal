<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Http\Request;
use App\Services\RecruitmentAnalytics;
use Illuminate\Validation\Rule;

class RecruiterDashboardController extends Controller
{
    public function __invoke(Request $request, Company $company, CompanyRecruitmentQueries $queries, RecruitmentAnalytics $analytics)
    {
        $this->authorize('viewRecruitment', $company);
        $days = (int) ($request->validate(['days' => ['nullable', Rule::in(RecruitmentAnalytics::WINDOWS)]])['days'] ?? 30);
        $cohort = $analytics->cohort($request->user(), $company, $days);
        $counts = $queries->cachedCompanyCounts($request->user(), $company);
        $applications = $queries->applications($request->user(), $company)->appends(['days' => $days]);

        return response()->view('company.dashboard', compact('company', 'counts', 'applications', 'cohort'))
            ->header('Cache-Control', 'private, no-store');
    }
}
