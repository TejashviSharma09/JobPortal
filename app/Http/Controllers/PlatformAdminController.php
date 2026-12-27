<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;

class PlatformAdminController extends Controller
{
    public function __invoke()
    {
        $this->authorize('access-platform-admin');

        // Aggregate operational summary only. No tenant-level records or CVs.
        return response()->view('platform-admin.index', [
            'userCount' => User::count(),
            'companyCount' => Company::count(),
            'openReports' => \App\Models\JobReport::where('status', 'open')->count(),
            'heldJobs' => \App\Models\Job::withTrashed()->whereNotNull('moderation_blocked_at')->count(),
            'verifiedCompanies' => Company::whereNotNull('verified_at')->count(),
        ])->header('Cache-Control', 'private, no-store');
    }
}