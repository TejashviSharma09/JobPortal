<?php

namespace Database\Factories;

use App\Models\Resume;
use App\Models\CandidateProfile;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Resume> */
class ResumeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'candidate_profile_id' => CandidateProfile::factory(),
            'disk' => 'private',
            'path' => 'resumes/fixtures/'.Str::uuid().'.pdf',
            'original_name' => 'resume.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
        ];
    }
}