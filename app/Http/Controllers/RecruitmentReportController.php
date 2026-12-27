<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateRecruitmentReport;
use App\Models\Company;
use App\Models\RecruitmentReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;
use App\Services\AuditTrail;
use App\Services\RecruitmentAnalytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecruitmentReportController extends Controller
{
    public function index(Request $request, Company $company)
    {
        Gate::authorize('viewRecruitment', $company);
        $reports = RecruitmentReport::query()->where('company_id', $company->id)
            ->where('requested_by', $request->user()->id)->latest('id')->paginate(20);
        return response()->view('company.reports', compact('company', 'reports'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Company $company): JsonResponse|RedirectResponse
    {
        Gate::authorize('viewRecruitment', $company);
        $days = (int) ($request->validate(['days' => ['nullable', Rule::in(RecruitmentAnalytics::WINDOWS)]])['days'] ?? 30);
        $report = DB::transaction(function () use ($request, $company, $days) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = \App\Models\User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('viewRecruitment', $company);
            $report = RecruitmentReport::forceCreate([
                'company_id' => $company->id, 'requested_by' => $actor->id,
                'status' => 'pending', 'cohort_days' => $days,
            ]);
            AuditTrail::record($actor, $company->id, 'report.requested', 'recruitment_report', $report->id, ['days' => $days]);
            return $report;
        });

        try {
            GenerateRecruitmentReport::dispatch($report->id)->onQueue('reports')->afterCommit();
        } catch (Throwable) {
            // A queue failure can occur after creating the report; never hide
            // the persisted request or overwrite a report a worker completed.
            RecruitmentReport::query()->whereKey($report->id)->where('status', 'pending')
                ->update(['status' => 'failed']);
            Log::warning('Recruitment report enqueue failed.');
            if ($request->boolean('web') && !$request->expectsJson()) {
                return redirect()->route('recruitment-reports.index', $company)->with('error', __('Report enqueue failed.'));
            }
            return response()->json(['id' => $report->id, 'status' => 'failed'], 503);
        }

        if ($request->boolean('web') && !$request->expectsJson()) {
            return redirect()->route('recruitment-reports.index', $company)->with('success', __('Report requested. Refresh to check its status.'));
        }
        return response()->json([
            'id' => $report->id,
            'status' => $report->fresh()->status,
            'status_url' => route('recruitment-reports.show', $report),
        ], 202)->header('Cache-Control', 'private, no-store');
    }

    public function show(RecruitmentReport $report): JsonResponse
    {
        Gate::authorize('view', $report);
        return response()->json([
            'id' => $report->id,
            'status' => $report->status,
            'download_url' => $report->status === 'completed' ? route('recruitment-reports.download', $report) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function download(RecruitmentReport $report)
    {
        Gate::authorize('view', $report);
        abort_unless($report->status === 'completed' && is_string($report->path), 404);
        // Only server-generated UUID report paths under this report's directory.
        $prefix = "reports/recruitment/{$report->id}/";
        abort_unless(str_starts_with($report->path, $prefix)
            && preg_match('/^[0-9a-f-]{36}\.csv$/D', substr($report->path, strlen($prefix)))
            && \Illuminate\Support\Str::isUuid(substr($report->path, strlen($prefix), -4)), 404);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($report->path), 404);
        return $disk->download($report->path, "recruitment-report-{$report->id}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
