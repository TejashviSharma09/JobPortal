<?php

namespace App\Http\Controllers;

use App\Actions\ModeratePlatform;
use App\Models\AuditEntry;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlatformModerationController extends Controller
{
    public function companies(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'verification' => ['nullable', Rule::in(['verified', 'unverified'])]]);
        $companies = Company::query()->select(['id', 'name', 'website', 'verified_at', 'verification_revision', 'google_place_id'])
            ->when($data['search'] ?? null, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->when(($data['verification'] ?? null) === 'verified', fn ($q) => $q->whereNotNull('verified_at'))
            ->when(($data['verification'] ?? null) === 'unverified', fn ($q) => $q->whereNull('verified_at'))
            ->latest('id')->paginate(20)->appends($data);
        return response()->view('platform-admin.companies', compact('companies'))->header('Cache-Control', 'private, no-store');
    }

    public function jobs(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'hold' => ['nullable', Rule::in(['held', 'clear'])]]);
        $jobs = Job::withTrashed()->select(['id', 'company_id', 'title', 'status', 'deleted_at', 'moderation_blocked_at'])
            ->with('company:id,name')
            ->when($data['search'] ?? null, fn ($q, $term) => $q->where('title', 'like', "%{$term}%"))
            ->when(($data['hold'] ?? null) === 'held', fn ($q) => $q->whereNotNull('moderation_blocked_at'))
            ->when(($data['hold'] ?? null) === 'clear', fn ($q) => $q->whereNull('moderation_blocked_at'))
            ->latest('id')->paginate(20)->appends($data);
        return response()->view('platform-admin.jobs', compact('jobs'))->header('Cache-Control', 'private, no-store');
    }

    public function job(Job $job)
    {
        $job->load('company:id,name');
        $reports = JobReport::where('job_id', $job->id)->latest('id')->paginate(15);
        return response()->view('platform-admin.job', compact('job', 'reports'))->header('Cache-Control', 'private, no-store');
    }

    public function reports(Request $request)
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'resolved', 'dismissed', 'all'])]]);
        $status = $data['status'] ?? 'open';
        $reports = JobReport::with('job:id,title,company_id,deleted_at')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(20)->appends($data);
        return response()->view('platform-admin.reports', compact('reports', 'status'))->header('Cache-Control', 'private, no-store');
    }

    public function audit(Request $request)
    {
        $data = $request->validate(['company_id' => ['nullable', 'integer', 'min:1'], 'visibility' => ['nullable', Rule::in(['company', 'platform'])]]);
        $entries = AuditEntry::query()
            ->when($data['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))
            ->when($data['visibility'] ?? null, fn ($q, $visibility) => $q->where('visibility', $visibility))
            ->latest('id')->paginate(30)->appends($data);
        return response()->view('platform-admin.audit', compact('entries'))->header('Cache-Control', 'private, no-store');
    }

    public function verify(Request $request, Company $company, ModeratePlatform $action)
    {
        $data = $request->validate(['verified' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'between:1,4294967294']]);
        $action->verify($request->user(), $company, $request->boolean('verified'), (int) $data['revision']);
        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('platform-admin.companies')->with('success', __('Company verification updated.'));
    }

    public function hold(Request $request, Job $job, ModeratePlatform $action)
    {
        $data = $request->validate(['blocked' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'between:1,4294967294'], 'reason' => ['required', 'string', 'max:500']]);
        $action->hold($request->user(), $job, $request->boolean('blocked'), (int) $data['revision'], $data['reason']);
        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('platform-admin.job', $job)->with('success', __('Job moderation updated.'));
    }

    public function resolve(Request $request, JobReport $report, ModeratePlatform $action)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['resolved', 'dismissed'])], 'resolution' => ['required', 'string', 'max:500']]);
        $action->resolve($request->user(), $report, $data['status'], $data['resolution']);
        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('platform-admin.job', $report->job_id)->with('success', __('Report decided.'));
    }
}
