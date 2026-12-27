<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\Location;
use App\Models\Skill;
use App\Http\Requests\CandidateSearchRequest;
use App\Services\JobSearchFilters;

class RecruiterCandidateProfileController extends Controller
{
    public function index(Company $company, CandidateSearchRequest $request)
    {
        $this->authorize('viewRecruitment', $company);
        $filters = JobSearchFilters::normalize($request->validated());
        $query = CandidateProfile::discoverable()
            ->select(['id', 'user_id', 'headline', 'location_id', 'experience_months'])
            ->where('user_id', '!=', $request->user()->id)
            ->with(['user:id,name', 'location:id,city,region,country_code', 'skills:id,name'])
            ->when($filters['search'] ?? null, fn ($q, $search) =>
                $q->where(fn ($text) => $text->where('headline', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"))))
            ->when($filters['location'] ?? null, fn ($q, $location) => $q->whereHas('location', fn ($record) =>
                $record->where(fn ($parts) => $parts->where('city', 'like', "%{$location}%")->orWhere('region', 'like', "%{$location}%")
                    ->orWhere('country_code', 'like', "%{$location}%"))))
            ->when($filters['skill_name'] ?? null, fn ($q, $name) => $q->whereHas('skills', fn ($skill) => $skill->where('skills.name', 'like', "%{$name}%")))
            ->when(isset($filters['location_id']), fn ($q) => $q->where('location_id', $filters['location_id']))
            ->when(isset($filters['min_months']), fn ($q) => $q->where('experience_months', '>=', $filters['min_months']))
            ->when(isset($filters['max_months']), fn ($q) => $q->where('experience_months', '<=', $filters['max_months']));
        foreach ($filters['skills'] ?? [] as $skillId) {
            $query->whereHas('skills', fn ($skill) => $skill->where('skills.id', $skillId));
        }

        $profiles = $query->orderByDesc('id')->paginate(15)->appends($filters);
        $skills = Skill::orderBy('name')->limit(100)->get()->merge(Skill::whereIn('id', $filters['skills'] ?? [])->get())->unique('id')->sortBy('name');
        $locations = Location::orderBy('city')->limit(100)->get()->merge(Location::whereKey($filters['location_id'] ?? 0)->get())->unique('id')->sortBy('city');

        return response()->view('candidate.search', compact('company', 'profiles', 'filters', 'skills', 'locations'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Company $company, CandidateProfile $candidateProfile)
    {
        $this->authorize('viewForRecruitment', [$candidateProfile, $company]);

        // No resumes, contact details or application history in this view.
        $profile = CandidateProfile::discoverable()->with([
            'user:id,name', 'location:id,city,region,country_code', 'skills:id,name',
            'educations', 'workExperiences',
        ])->findOrFail($candidateProfile->id);

        return response()->view('candidate.recruiter-show', compact('profile'))
            ->header('Cache-Control', 'private, no-store');
    }
}
