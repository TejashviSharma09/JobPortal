<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Http\Request;

class RecruiterDashboardController extends Controller
{
    public function __invoke(Request $request, Company $company, CompanyRecruitmentQueries $queries)
    {
        $this->authorize('viewRecruitment', $company);
        $counts = $queries->cachedCompanyCounts($request->user(), $company);
        $applications = $queries->applications($request->user(), $company);

        return response()->view('company.dashboard', compact('company', 'counts', 'applications'))
            ->header('Cache-Control', 'private, no-store');
    }
}
