<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Job;
use App\Services\Api\SaveJobIdempotently;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;

class AccountController
{
    public function show(Request $request)
    {
        $user = $request->user();

        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'verified' => $user->hasVerifiedEmail(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function savedJobs(Request $request)
    {
        $jobs = Job::query()->publiclyVisible()
            ->whereIn('job_listings.id', $request->user()->savedJobs()->select('job_id'))
            ->orderByDesc('job_listings.id')->paginate(15, ['id', 'title']);

        return response()->json([
            'data' => $jobs->getCollection()->map(fn (Job $job) => ['id' => $job->id, 'title' => $job->title])->values(),
            'meta' => ['current_page' => $jobs->currentPage(), 'last_page' => $jobs->lastPage(), 'total' => $jobs->total()],
        ])->header('Cache-Control', 'no-store');
    }

    public function saveJob(Request $request, SaveJobIdempotently $action)
    {
        abort_unless($request->user()->currentAccessToken() instanceof TransientToken, 403);
        $data = $request->validate(['job_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX]]);

        return $action->execute($request, (int) $data['job_id']);
    }

    // Harmless same-origin SPA demonstration of a CSRF-protected POST.
    public function checkSession(Request $request)
    {
        abort_unless($request->user()->currentAccessToken() instanceof TransientToken, 403);

        return response()->json(['data' => ['authenticated' => true]])->header('Cache-Control', 'no-store');
    }
}
