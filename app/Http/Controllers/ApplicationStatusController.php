<?php

namespace App\Http\Controllers;

use App\Actions\TransitionApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Http\Requests\UpdateApplicationStatusRequest;
use App\Models\JobApplication;

class ApplicationStatusController extends Controller
{
    public function update(UpdateApplicationStatusRequest $request, JobApplication $jobApplication, TransitionApplicationStatus $action)
    {
        $action->execute(
            $request->user(),
            $jobApplication,
            ApplicationStatus::from($request->validated('expected_status')),
            ApplicationStatus::from($request->validated('status')),
        );

        return redirect()->route('employer-job-post.applications', $jobApplication->job_id)
            ->with('success', 'Application status updated.');
    }
}
