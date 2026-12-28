<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCandidateProfileRequest;
use App\Models\Location;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CandidateProfileController extends Controller
{
    public function edit(Request $request)
    {
        $profile = $request->user()->candidateProfile()->with(['skills:id,name', 'educations', 'workExperiences'])->first();
        $selectedSkills = $profile?->skills->modelKeys() ?? [];
        $skills = Skill::orderBy('name')->orderBy('id')->limit(100)->get()
            ->merge(Skill::whereIn('id', $selectedSkills)->get())->sortBy('name');
        $locations = Location::orderBy('city')->orderBy('id')->limit(100)->get()
            ->merge(Location::whereKey($profile?->location_id ?? 0)->get())->sortBy('city');
        $resumes = $request->user()->resumes()->orderByDesc('resumes.id')->paginate(15);

        return view('candidate.edit', compact('profile', 'selectedSkills', 'skills', 'locations', 'resumes'));
    }

    public function update(UpdateCandidateProfileRequest $request)
    {
        DB::transaction(function () use ($request) {
            // Serialize first profile creation, uploads and concurrent profile edits.
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail(), 403);
            $profile = $user->candidateProfile()->firstOrNew([]);
            $profile->fill($request->safe()->only(['headline', 'location_id', 'experience_months', 'visibility']));
            if (!$profile->saveOrFail()) {
                throw new \RuntimeException('Candidate profile could not be saved.');
            }
            if ($request->has('skills_present') || $request->has('skills')) {
                $changes = $profile->skills()->sync($request->validated('skills', []));
                if ($changes['attached'] || $changes['detached']) {
                    $profile->forceFill(['recommendations_generated_at' => null, 'recommendations_signature' => null])->saveOrFail();
                    DB::table('candidate_job_recommendations')->where('candidate_profile_id', $profile->id)->delete();
                }
            }
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('candidate-profile.edit')->with('success', __('Candidate profile updated.'));
    }
}