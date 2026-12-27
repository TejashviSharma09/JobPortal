<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\SavedJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SavedJobController extends Controller
{
    public function index(Request $request)
    {
        // Keep bookmarks removable even after a listing becomes unavailable.
        $savedJobs = $request->user()->savedJobs()->with([
            'job' => fn ($query) => $query->publiclyVisible()->cardColumns(),
            'job.company:id,name',
            'job.employer:id,company_name,company_id',
            'job.categoryRecord:id,name',
            'job.locationRecord:id,country_code,region,city',
        ])->orderByDesc('id')->paginate(15);

        return response()->view('candidate.saved-jobs', compact('savedJobs'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Job $job)
    {
        DB::transaction(function () use ($request, $job) {
            Job::publiclyVisible()->whereKey($job->id)->lockForUpdate()->firstOrFail();

            SavedJob::upsert([
                ['user_id' => $request->user()->id, 'job_id' => $job->id],
            ], ['user_id', 'job_id'], ['updated_at']);
        });

        return to_route('saved-jobs.index')->with('success', __('Job saved.'));
    }

    public function destroy(Request $request, int $jobId)
    {
        // Intentionally no Job binding: archived/unpublished jobs can be removed.
        $request->user()->savedJobs()->where('job_id', $jobId)->delete();

        return to_route('saved-jobs.index')->with('success', __('Job removed from saved jobs.'));
    }
}
