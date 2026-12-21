<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Company;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecruitmentArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_supports_multiple_recruiters_and_users_can_join_multiple_companies(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $company = Company::create(['name' => 'Acme', 'slug' => 'acme']);
        $other = Company::create(['name' => 'Beta', 'slug' => 'beta']);

        $company->users()->attach($first->id, ['role' => 'owner', 'status' => 'active']);
        $company->users()->attach($second->id, ['role' => 'recruiter', 'status' => 'active']);
        $other->users()->attach($first->id, ['role' => 'recruiter', 'status' => 'active']);

        $this->assertCount(2, $company->users);
        $this->assertCount(2, $first->companies);
        // $this->assertSame('owner', $company->users->find($first->id)->pivot->role);
        $this->assertSame(MembershipRole::Owner, $company->users->find($first->id)->pivot->role);
    }

    public function test_duplicate_memberships_are_rejected_by_database(): void
    {
        $user = User::factory()->create();
        $company = Company::create(['name' => 'Acme', 'slug' => 'acme']);
        $attributes = ['role' => 'recruiter', 'status' => 'active'];

        $company->users()->attach($user->id, $attributes);

        $this->expectException(QueryException::class);
        $company->users()->attach($user->id, $attributes);
    }

    public function test_candidate_has_skills_and_multiple_resume_versions(): void
    {
        $candidate = User::factory()->create()->candidateProfile()->create([
            'headline' => 'Backend engineer',
            'experience_months' => 36,
        ]);

        $skill = Skill::create(['name' => 'PHP', 'slug' => 'php']);
        $candidate->skills()->attach($skill->id);

        foreach (['one', 'two'] as $version) {
            // Metadata fixtures only; no actual files are required for this database test.
            $resume = $candidate->resumes()->make();
            $resume->forceFill([
                'disk' => 'private',
                'path' => "resumes/{$version}.pdf",
                'original_name' => "cv-{$version}.pdf",
                'mime_type' => 'application/pdf',
                'size_bytes' => 1024,
            ])->save();
        }

        $this->assertCount(1, $candidate->skills);
        $this->assertCount(2, $candidate->resumes);
        $this->assertArrayNotHasKey('path', $candidate->resumes->first()->toArray());
    }

    public function test_duplicate_candidate_profiles_are_rejected_by_database(): void
    {
        $user = User::factory()->create();
        $user->candidateProfile()->create(['headline' => 'Engineer']);

        $this->expectException(QueryException::class);
        $user->candidateProfile()->create(['headline' => 'Designer']);
    }
}