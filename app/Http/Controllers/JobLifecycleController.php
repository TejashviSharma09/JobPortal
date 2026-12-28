<?php

namespace App\Http\Controllers;

use App\Actions\DuplicateJob;
use App\Actions\JobLifecycle;
use App\Http\Requests\CancelJobReviewRequest;
use App\Http\Requests\PublishJobRequest;
use App\Http\Requests\RejectJobRequest;
use App\Models\Job;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class JobLifecycleController extends Controller
{
    public function submit(Request $request, Job $job, JobLifecycle $lifecycle)
    {
        $job = $lifecycle->submit($request->user(), $job);

        return $request->is('api/v1/spa/*') ? response()->noContent() : $this->backToJobs($job, __('Job submitted for approval.'));
    }

    public function publish(PublishJobRequest $request, Job $job, JobLifecycle $lifecycle)
    {
        $expiry = $request->validated('expires_at');
        $schedule = $request->validated('scheduled_publish_at');
        $job = $lifecycle->publish(
            $request->user(), $job,
            $expiry ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $expiry, 'UTC') : null,
            $schedule ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $schedule, 'UTC') : null,
            $request->validated('review_version'),
        );

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return $this->backToJobs($job, $schedule ? __('Job approved and scheduled.') : __('Job published.'));
    }

    public function reject(RejectJobRequest $request, Job $job, JobLifecycle $lifecycle)
    {
        $job = $lifecycle->reject($request->user(), $job, $request->validated('reason'), $request->validated('review_version'));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return $this->backToJobs($job, __('Job rejected. It can be edited and resubmitted.'));
    }

    public function cancel(CancelJobReviewRequest $request, Job $job, JobLifecycle $lifecycle)
    {
        $job = $lifecycle->cancelReview($request->user(), $job, $request->validated('expected_status'), $request->validated('review_version'));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return $this->backToJobs($job, __('Job returned to draft.'));
    }

    public function duplicate(Request $request, Job $job, DuplicateJob $action)
    {
        $copy = $action->execute($request->user(), $job);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('employer-job-post.edit', $copy)->with('success', __('Draft copy created.'));
    }

    public function preview(Job $job)
    {
        $this->authorize('viewApplications', $job);
        $job->load(['company', 'employer', 'locationRecord', 'categoryRecord']);

        return response()->view('employer_job_post.preview', compact('job'))->header('Cache-Control', 'private, no-store');
    }

    public function close(Request $request, Job $job, JobLifecycle $lifecycle)
    {
        $job = $lifecycle->close($request->user(), $job);

        return $request->is('api/v1/spa/*') ? response()->noContent() : $this->backToJobs($job, __('Job closed.'));
    }

    private function backToJobs(Job $job, string $message)
    {
        return to_route('employer-job-post.index', ['company_id' => $job->company_id])->with('success', $message);
    }
}
