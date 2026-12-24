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

class RecruitmentReportController extends Controller
{
    public function store(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('viewRecruitment', $company);
        $report = RecruitmentReport::forceCreate([
            'company_id' => $company->id,
            'requested_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        try {
            GenerateRecruitmentReport::dispatch($report->id)->onQueue('reports')->afterCommit();
        } catch (Throwable) {
            // A queue failure can occur after creating the report; never hide
            // the persisted request or overwrite a report a worker completed.
            RecruitmentReport::query()->whereKey($report->id)->where('status', 'pending')
                ->update(['status' => 'failed']);
            Log::warning('Recruitment report enqueue failed.');
            return response()->json(['id' => $report->id, 'status' => 'failed'], 503);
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
