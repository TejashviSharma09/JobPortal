<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\JobRecommendations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JobRecommendationController extends Controller
{
    public function index(Request $request, JobRecommendations $recommendations)
    {
        $profile = $request->user()->candidateProfile()->first();
        $jobs = $profile ? $recommendations->page($profile) : null;

        return response()->view('discovery.recommendations', compact('profile', 'jobs'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail(), 403);
            $profile = $user->candidateProfile()->lockForUpdate()->first();
            if (!$profile || ($request->boolean('enabled') && !$profile->skills()->exists())) {
                throw ValidationException::withMessages(['enabled' => __('Create a candidate profile and select skills first.')]);
            }
            $enabled = $request->boolean('enabled');
            if ($profile->recommendations_enabled !== $enabled) {
                $profile->forceFill(['recommendations_enabled' => $enabled, 'recommendations_generated_at' => null,
                    'recommendations_signature' => null])->saveOrFail();
                DB::table('candidate_job_recommendations')->where('candidate_profile_id', $profile->id)->delete();
            }
        }, 3);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('recommendations.index')->with('success', __('Recommendation preference saved.'));
    }
}
