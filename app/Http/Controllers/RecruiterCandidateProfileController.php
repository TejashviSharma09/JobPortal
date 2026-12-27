<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\Company;

class RecruiterCandidateProfileController extends Controller
{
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
