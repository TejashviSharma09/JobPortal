<?php

namespace App\Http\Controllers;

use App\Actions\WithdrawJobApplication;
use App\Models\JobApplication;
use Illuminate\Http\Request;

class MyJobApplicationController extends Controller
{
    public function index(Request $request)
    {

        $this->authorize("viewAny", JobApplication::class); 

        $applications = $request->user()->jobApplications()
            ->select(['id', 'user_id', 'job_id', 'status', 'withdrawn_at', 'expected_salary',
                'expected_salary_amount', 'expected_salary_currency', 'expected_salary_period', 'created_at'])
            ->with([
                'job' => fn ($query) => $query->tenantResolved()->cardColumns(),
                'job.company:id,name',
                'job.employer:id,company_name,company_id',
                'job.categoryRecord:id,name',
                'job.locationRecord:id,country_code,region,city',
            ])
            ->latest()->orderByDesc('id')->paginate(15);

        if ($request->ajax() && $request->expectsJson()) {
            return response()->json(['html' => view('my_job_application.application-rows', compact('applications'))->render(),
                'next' => $applications->nextPageUrl()])->header('Cache-Control', 'private, no-store');
        }
        return response()->view('my_job_application.index', compact('applications'))->header('Cache-Control', 'private, no-store');
    }

    public function history(JobApplication $myJobApplication)
    {
        $this->authorize('viewHistory', $myJobApplication);
        $history = $myJobApplication->statusHistory()
            ->select(['id', 'job_application_id', 'from_status', 'to_status', 'source', 'occurred_at'])
            ->orderByDesc('id')->paginate(20);

        return view('my_job_application.history', ['application' => $myJobApplication, 'history' => $history]);
    }

    public function withdraw(Request $request, JobApplication $myJobApplication, WithdrawJobApplication $action)
    {
        $this->authorize('withdraw', $myJobApplication);
        $action->execute($request->user(), $myJobApplication);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('my-job-applications.index')->with('success', __('Application withdrawn.'));
    }

    // Compatibility with stale forms: no destructive deletion is possible.
    public function destroy(Request $request, JobApplication $myJobApplication, WithdrawJobApplication $action)
    {
        return $this->withdraw($request, $myJobApplication, $action);
    }
    
}
