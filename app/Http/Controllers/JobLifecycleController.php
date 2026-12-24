<?php

namespace App\Http\Controllers;

use App\Actions\JobLifecycle;
use App\Http\Requests\PublishJobRequest;
use App\Models\Job;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class JobLifecycleController extends Controller
{
    public function publish(PublishJobRequest $request, Job $job, JobLifecycle $lifecycle)
    {
        $expiry = $request->validated('expires_at');
        $job = $lifecycle->publish(
            $request->user(), $job,
            $expiry ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $expiry, 'UTC') : null,
        );

        return redirect()->route('employer-job-post.index', ['company_id' => $job->company_id])
            ->with('success', 'Job published.');
    }

    public function close(Request $request, Job $job, JobLifecycle $lifecycle)
    {
        $job = $lifecycle->close($request->user(), $job);

        return redirect()->route('employer-job-post.index', ['company_id' => $job->company_id])
            ->with('success', 'Job closed.');
    }
}