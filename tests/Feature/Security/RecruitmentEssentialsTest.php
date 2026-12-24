<?php

namespace Tests\Feature\Security;

use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Location;
use App\Models\Resume;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RecruitmentEssentialsTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, string $role, string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function uploadResume(User $user): Resume
    {
        $this->actingAs($user)->post(route('resumes.store'), [
            'resume' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
            'disk' => 'public', 'path' => 'spoofed.pdf', 'candidate_profile_id' => 999999,
        ])->assertRedirect(route('candidate-profile.edit'));

        return $user->resumes()->sole();
    }

    public function test_verified_nonmember_has_no_company_policy_privileges(): void
    {
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $foreign = User::factory()->create();
        $suspended = $this->member($company, 'admin', 'suspended');

        foreach ([$foreign, $suspended] as $actor) {
            foreach (['viewRecruitment', 'manageRecruiters', 'manageOwnership', 'update'] as $ability) {
                $this->assertFalse(Gate::forUser($actor)->allows($ability, $company));
            }
        }
        $this->assertTrue(Gate::forUser($owner)->allows('manageOwnership', $company));
    }

    public function test_candidate_edits_only_own_profile_and_validated_skills(): void
    {
        $this->withoutVite();
        $candidate = User::factory()->create();
        $other = CandidateProfile::factory()->create(['headline' => 'Private foreign headline']);
        $location = Location::factory()->create();
        $skill = Skill::factory()->create();

        $this->actingAs($candidate)->get(route('candidate-profile.edit'))->assertOk()
            ->assertDontSee('Private foreign headline');
        $this->patch(route('candidate-profile.update'), [
            'headline' => 'Backend Engineer', 'experience_months' => 36, 'location_id' => $location->id,
            'skills' => [$skill->id], 'user_id' => $other->user_id, 'id' => $other->id,
        ])->assertRedirect(route('candidate-profile.edit'));
        $profile = $candidate->candidateProfile()->sole();
        $this->assertSame('Backend Engineer', $profile->headline);
        $this->assertEquals($location->id, $profile->location_id);
        $this->assertEquals([$skill->id], $profile->skills()->pluck('skills.id')->all());
        $this->assertSame('Private foreign headline', $other->fresh()->headline);

        $this->patchJson(route('candidate-profile.update'), [
            'experience_months' => -1, 'skills' => [999999],
        ])->assertUnprocessable()->assertJsonValidationErrors(['experience_months', 'skills.0']);
        $this->patch(route('candidate-profile.update'), ['headline' => 'Updated'])->assertRedirect();
        $this->assertEquals([$skill->id], $profile->skills()->pluck('skills.id')->all());
        $this->patch(route('candidate-profile.update'), ['skills_present' => '1'])->assertRedirect();
        $this->assertCount(0, $profile->skills()->get());
        $this->assertDatabaseCount('candidate_profiles', 2);
    }

    public function test_resume_upload_owner_download_and_foreign_selection_denied(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $candidate = User::factory()->create();
        $other = User::factory()->create();
        $company = Company::factory()->create();
        $recruiter = $this->member($company, 'recruiter');
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);
        $resume = $this->uploadResume($candidate);

        $this->assertSame('private', $resume->disk);
        $this->assertStringStartsWith("resumes/users/{$candidate->id}/", $resume->path);
        $this->assertNotEmpty($resume->sha256);
        Storage::disk('private')->assertExists($resume->path);
        $this->get(route('resumes.show', $resume))->assertDownload("Resume-{$resume->id}.pdf");
        $this->get(route('job.application.create', $job))->assertOk()->assertSee($resume->original_name);
        $this->actingAs($recruiter)->get(route('resumes.show', $resume))->assertForbidden();
        $this->actingAs($other)->get(route('resumes.show', $resume))->assertForbidden();
        $this->get(route('job.application.create', $job))->assertOk()->assertDontSee($resume->original_name);
        $this->postJson(route('job.application.store', $job), [
            'expected_salary' => 50000, 'resume_id' => $resume->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('resume_id');
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertEmpty(Storage::disk('private')->allFiles('cvs'));
    }

    public function test_selected_resume_creates_independent_application_snapshot(): void
    {
        Storage::fake('private');
        $candidate = User::factory()->create();
        $job = Job::factory()->create();
        $resume = $this->uploadResume($candidate);

        $this->post(route('job.application.store', $job), [
            'expected_salary' => 50000, 'resume_id' => $resume->id,
        ])->assertRedirect(route('my-job-applications.index'));
        $application = JobApplication::sole();
        $this->assertEquals($resume->id, $application->resume_id);
        $this->assertNotSame($resume->path, $application->cv_path);
        $this->assertSame(Storage::disk('private')->get($resume->path), Storage::disk('private')->get($application->cv_path));
        // Compatibility DELETE now records withdrawal without destroying the snapshot.
        $this->delete(route('my-job-applications.destroy', $application))->assertRedirect();
        $this->assertSame('withdrawn', $application->fresh()->status->value);
        Storage::disk('private')->assertExists($application->cv_path);
        Storage::disk('private')->assertExists($resume->path);
        $this->assertModelExists($resume);
    }

    public function test_resume_validation_and_metadata_failure_leave_no_new_files(): void
    {
        Storage::fake('private');
        $candidate = User::factory()->create();
        $this->actingAs($candidate)->postJson(route('resumes.store'), [
            'resume' => UploadedFile::fake()->create('not.pdf', 3000, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('resume');

        $this->postJson(route('resumes.store'), [
            'resume' => UploadedFile::fake()->create('resume.txt', 20, 'text/plain'),
        ])->assertUnprocessable()->assertJsonValidationErrors('resume');

        Resume::creating(fn () => throw new RuntimeException('Simulated insert failure'));
        $this->post(route('resumes.store'), [
            'resume' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
        ])->assertServerError();
        $this->assertDatabaseCount('resumes', 0);
        $this->assertDatabaseCount('candidate_profiles', 0);
        $this->assertEmpty(Storage::disk('private')->allFiles('resumes'));
    }

    public function test_resume_snapshot_is_cleaned_on_failed_application_and_original_preserved(): void
    {
        Storage::fake('private');
        $candidate = User::factory()->create();
        $job = Job::factory()->create();
        $resume = $this->uploadResume($candidate);

        JobApplication::creating(fn () => throw new RuntimeException('Simulated insert failure'));
        $this->post(route('job.application.store', $job), [
            'expected_salary' => 50000, 'resume_id' => $resume->id,
        ])->assertServerError();
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertEmpty(Storage::disk('private')->allFiles('cvs'));
        Storage::disk('private')->assertExists($resume->path);
    }

    public function test_application_requires_exactly_one_resume_source(): void
    {
        Storage::fake('private');
        $candidate = User::factory()->create();
        $job = Job::factory()->create();
        $resume = $this->uploadResume($candidate);
        $this->postJson(route('job.application.store', $job), [
            'expected_salary' => 50000,
        ])->assertUnprocessable()->assertJsonValidationErrors('cv');
        $this->postJson(route('job.application.store', $job), [
            'expected_salary' => 50000, 'resume_id' => $resume->id,
            'cv' => UploadedFile::fake()->create('another.pdf', 100, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('resume_id');
        Storage::disk('private')->delete($resume->path);
        $this->postJson(route('job.application.store', $job), [
            'expected_salary' => 50000, 'resume_id' => $resume->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('resume_id');
        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_company_profile_is_scoped_and_does_not_allow_ownership_or_slug_changes(): void
    {
        $this->withoutVite();
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $admin = $this->member($a, 'admin');
        $recruiter = $this->member($a, 'recruiter');

        $this->actingAs($admin)->get(route('company-profile.edit', $a))->assertOk();
        $this->patch(route('company-profile.update', $a), [
            'name' => 'Updated company', 'website' => 'https://example.com', 'description' => 'Recruitment',
            'slug' => 'spoof', 'company_id' => $b->id,
        ])->assertRedirect();
        $this->assertSame('Updated company', $a->fresh()->name);
        $this->assertSame($a->slug, $a->fresh()->slug);
        $this->assertSame($b->name, $b->fresh()->name);
        $this->patchJson(route('company-profile.update', $a), [
            'name' => 'Valid name', 'website' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors('website');
        $this->get(route('company-profile.edit', $b))->assertForbidden();
        $this->patch(route('company-profile.update', $b), ['name' => 'Foreign update'])->assertForbidden();
        $this->actingAs($recruiter)->patch(route('company-profile.update', $a), ['name' => 'Unauthorized'])->assertForbidden();
    }

    public function test_owner_provisions_and_suspends_recruiter_without_duplicate_or_self_promotion(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $target = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $data = ['email' => $target->email, 'role' => 'recruiter', 'confirmed' => '1'];

        $this->actingAs($owner)->get(route('company-members.index', $company))->assertOk();
        $this->postJson(route('company-members.store', $company), [
            'email' => $target->email, 'role' => 'recruiter',
        ])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->post(route('company-members.store', $company), $data)->assertRedirect();
        $membership = $company->memberships()->where('user_id', $target->id)->sole();
        $this->assertTrue(Gate::forUser($target)->allows('viewRecruitment', $company));
        $this->postJson(route('company-members.store', $company), $data)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(route('company-members.store', $company), array_replace($data, ['email' => $unverified->email]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patch(route('company-members.update', [$company, $membership->id]), [
            'role' => 'recruiter', 'status' => 'suspended',
        ])->assertRedirect();
        $this->assertFalse(Gate::forUser($target)->allows('viewRecruitment', $company));

        $ownerMember = $company->memberships()->where('user_id', $owner->id)->sole();
        $this->patch(route('company-members.update', [$company, $ownerMember->id]), [
            'role' => 'recruiter', 'status' => 'suspended',
        ])->assertForbidden();
        $this->assertTrue(Gate::forUser($owner)->allows('manageOwnership', $company));
        $this->patch(route('company-members.update', [$company, $membership->id]), [
            'role' => 'owner', 'status' => 'active',
        ])->assertForbidden();
    }

    public function test_owner_admin_recruiter_and_foreign_membership_boundaries(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $owner = $this->member($a, 'owner');
        $admin = $this->member($a, 'admin');
        $recruiter = $this->member($a, 'recruiter');
        $foreign = $this->member($b, 'recruiter');
        $otherAdmin = $this->member($a, 'admin');
        $new = User::factory()->create();
        $foreignMembership = $b->memberships()->where('user_id', $foreign->id)->sole();
        $adminMembership = $a->memberships()->where('user_id', $otherAdmin->id)->sole();
        $recruiterMembership = $a->memberships()->where('user_id', $recruiter->id)->sole();

        $this->actingAs($admin)->patch(route('company-members.update', [$a, $foreignMembership->id]), [
            'role' => 'viewer', 'status' => 'suspended',
        ])->assertNotFound();
        $this->get(route('company-members.index', $b))->assertForbidden();
        $this->patch(route('company-members.update', [$a, $adminMembership->id]), [
            'role' => 'recruiter', 'status' => 'suspended',
        ])->assertForbidden();
        $this->patch(route('company-members.update', [$a, $recruiterMembership->id]), [
            'role' => 'admin', 'status' => 'active',
        ])->assertForbidden();
        $this->post(route('company-members.store', $a), [
            'email' => $new->email, 'role' => 'admin', 'confirmed' => '1',
        ])->assertForbidden();
        $this->post(route('company-members.store', $a), [
            'email' => $new->email, 'role' => 'recruiter', 'confirmed' => '1',
        ])->assertRedirect();
        $this->actingAs($recruiter)->get(route('company-members.index', $a))->assertForbidden();
        $this->actingAs($owner)->patch(route('company-members.update', [$a, $adminMembership->id]), [
            'role' => 'recruiter', 'status' => 'active',
        ])->assertRedirect();
        $this->assertFalse(Gate::forUser($otherAdmin)->allows('manageRecruiters', $a));
        $this->assertTrue(Gate::forUser($foreign)->allows('viewRecruitment', $b));
    }

    public function test_unverified_user_cannot_access_essentials(): void
    {
        $unverified = User::factory()->unverified()->create();
        $company = Company::factory()->create();
        $company->users()->attach($unverified->id, ['role' => 'owner', 'status' => 'active']);
        $this->actingAs($unverified)->get(route('candidate-profile.edit'))->assertRedirect(route('verification.notice'));
        $this->post(route('resumes.store'), [])->assertRedirect(route('verification.notice'));
        $this->get(route('company-members.index', $company))->assertRedirect(route('verification.notice'));
    }
}