<?php

namespace App\Http\Controllers;

use App\Models\ApplicationStatusHistory;
use App\Models\AuditEntry;
use App\Models\Company;
use App\Models\Interview;
use App\Models\InterviewHistory;

class RecruiterActivityController extends Controller
{
    public function __invoke(Company $company)
    {
        $this->authorize('viewRecruitment', $company);
        $applicationIds = $company->jobApplications()->select('job_applications.id')->getQuery();
        $entries = AuditEntry::query()->where('company_id', $company->id)->where('visibility', 'company')
            ->latest('occurred_at')->orderByDesc('id')->paginate(20, ['*'], 'audit_page')->withQueryString();
        $applications = ApplicationStatusHistory::query()->whereIn('job_application_id', $applicationIds)
            ->latest('occurred_at')->orderByDesc('id')->paginate(20, ['*'], 'application_page')->withQueryString();
        $interviews = InterviewHistory::query()->whereIn('interview_id', Interview::query()
            ->whereIn('job_application_id', $applicationIds)->select('id'))
            ->latest('occurred_at')->orderByDesc('id')->paginate(20, ['*'], 'interview_page')->withQueryString();

        return response()->view('company.activity', compact('company', 'entries', 'applications', 'interviews'))
            ->header('Cache-Control', 'private, no-store');
    }
}
