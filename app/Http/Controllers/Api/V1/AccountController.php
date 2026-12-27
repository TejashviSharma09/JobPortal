<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Job;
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
            'data' => $jobs->items(),
            'meta' => ['current_page' => $jobs->currentPage(), 'last_page' => $jobs->lastPage(), 'total' => $jobs->total()],
        ])->header('Cache-Control', 'no-store');
    }

    // Harmless same-origin SPA demonstration of a CSRF-protected POST.
    public function checkSession(Request $request)
    {
        abort_unless($request->user()->currentAccessToken() instanceof TransientToken, 403);

        return response()->json(['data' => ['authenticated' => true]])->header('Cache-Control', 'no-store');
    }
}
