<?php

namespace App\Http\Controllers;

use App\Actions\TransitionApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Http\Requests\UpdateApplicationStatusRequest;
use App\Http\Requests\BulkApplicationStatusRequest;
use App\Models\Job;
use App\Models\JobApplication;

class ApplicationStatusController extends Controller
{
    public function bulk(BulkApplicationStatusRequest $request, Job $job, TransitionApplicationStatus $action)
    {
        $expected = array_map(fn ($status) => ApplicationStatus::from($status), $request->validated('applications'));
        $count = $action->bulk($request->user(), $job, $expected, ApplicationStatus::from($request->validated('status')));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('employer-job-post.applications', $job)->with('success', trans_choice('recruitment.applications_updated', $count, ['count' => \App\Services\Localization::number($count)]));
    }

    public function update(UpdateApplicationStatusRequest $request, JobApplication $jobApplication, TransitionApplicationStatus $action)
    {
        $action->execute(
            $request->user(),
            $jobApplication,
            ApplicationStatus::from($request->validated('expected_status')),
            ApplicationStatus::from($request->validated('status')),
        );

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('employer-job-post.applications', $jobApplication->job_id)
            ->with('success', __('Application status updated.'));
    }
}
