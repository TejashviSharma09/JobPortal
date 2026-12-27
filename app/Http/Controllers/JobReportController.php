<?php

namespace App\Http\Controllers;

use App\Actions\ModeratePlatform;
use App\Models\Job;
use App\Models\JobReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JobReportController extends Controller
{
    public function store(Request $request, Job $job, ModeratePlatform $action)
    {
        $data = $request->validate(['reason' => ['required', Rule::in(JobReport::REASONS)], 'details' => ['nullable', 'string', 'max:1000']]);
        $action->report($request->user(), $job, $data['reason'], $data['details'] ?? null);
        return to_route('jobs.show', $job)->with('success', __('Report submitted for platform review.'));
    }
}
