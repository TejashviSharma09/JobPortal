<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Skill;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class EloquentRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_membership_pivot_and_active_recruiter_filtering(): void
    {
        $company = Company::create(['name' => 'Acme', 'slug' => 'acme']);
        $recruiter = User::factory()->create();
        $suspended = User::factory()->create();
        $invited = User::factory()->create();
        $viewer = User::factory()->create();

        $company->users()->attach($recruiter->id, ['role' => 'recruiter', 'status' => 'active']);
        $company->users()->attach($suspended->id, ['role' => 'owner', 'status' => 'suspended']);
        $company->users()->attach($invited->id, ['role' => 'admin', 'status' => 'invited']);
        $company->users()->attach($viewer->id, ['role' => 'viewer', 'status' => 'active']);

        $membership = $company->users()->whereKey($recruiter->id)->firstOrFail()->pivot;

        $this->assertInstanceOf(CompanyMembership::class, $membership);
        $this->assertNotNull($membership->id);
        $this->assertTrue($membership->canRecruit());
        $this->assertSame([$recruiter->id], $company->activeRecruiters()->pluck('users.id')->all());
        $this->assertTrue($recruiter->activeRecruitingCompanies()->whereKey($company->id)->exists());

        foreach ([$suspended, $invited, $viewer, User::factory()->create()] as $denied) {
            $this->assertFalse(Gate::forUser($denied)->allows('viewRecruitment', $company));
        }

        // Trusted transition, not mass assignment of request input.
        $membership->status = 'suspended';
        $membership->save();
        $this->assertFalse(Gate::forUser($recruiter)->allows('viewRecruitment', $company));
    }

    public function test_company_through_relationship_includes_archived_jobs_and_excludes_other_companies(): void
    {
        $actor = User::factory()->create();
        $company = Company::create(['name' => 'Acme', 'slug' => 'acme']);
        $other = Company::create(['name' => 'Beta', 'slug' => 'beta']);
        $company->users()->attach($actor->id, ['role' => 'owner', 'status' => 'active']);

        $job = $this->jobFor($company, $actor);
        $archived = $this->jobFor($company, $actor);
        $foreign = $this->jobFor($other, $actor);
        $candidate = User::factory()->create();

        $one = JobApplication::factory()->for($job)->for($candidate)->create();
        $two = JobApplication::factory()->for($archived)->for($candidate)->create();
        JobApplication::factory()->for($foreign)->for($candidate)->create();
        $archived->delete();

        $this->assertTrue($job->hasUserApplied($candidate));
        $this->assertTrue($job->hasUserApplied($candidate->id));
        $this->assertFalse($job->hasUserApplied($actor));
        $this->assertTrue($two->fresh()->job->trashed());
        $this->assertEqualsCanonicalizing(
            [$one->id, $two->id],
            $company->jobApplications()->pluck('job_applications.id')->all(),
        );

        $profile = $candidate->candidateProfile()->create(['headline' => 'Laravel developer', 'visibility' => 'recruiters']);
        $skill = Skill::create(['name' => 'Laravel', 'slug' => 'laravel']);
        $profile->skills()->attach($skill->id);

        $queries = app(CompanyRecruitmentQueries::class);
        $jobs = $queries->jobs($actor, $company);
        $this->assertSame(2, $jobs->total());
        foreach ($jobs as $listing) {
            $this->assertEquals(1, $listing->job_applications_count);
            $this->assertTrue($listing->relationLoaded('creator'));
        }

        $applications = $queries->applications($actor, $company, 'laravel');
        $this->assertSame(2, $applications->total());
        $this->assertSame(0, $queries->applications($actor, $company, 'python')->total());

        // Accessing preloaded relations must not emit an extra query per application.
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            foreach ($applications as $application) {
                $this->assertTrue($application->relationLoaded('job'));
                $this->assertTrue($application->relationLoaded('user'));
                $this->assertSame($candidate->id, $application->user->id);
                $this->assertSame($company->id, $application->job->company_id);
            }

            $this->assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_recruitment_queries_reject_non_members(): void
    {
        $company = Company::create(['name' => 'Acme', 'slug' => 'acme']);

        $this->expectException(AuthorizationException::class);
        app(CompanyRecruitmentQueries::class)->applications(User::factory()->create(), $company);
    }

    public function test_user_can_access_own_resumes_through_candidate_profile(): void
    {
        $user = User::factory()->create();
        $profile = $user->candidateProfile()->create(['headline' => 'Engineer']);
        $otherProfile = User::factory()->create()->candidateProfile()->create();

        $resume = $profile->resumes()->make();
        $resume->forceFill([
            'path' => 'resumes/own.pdf',
            'original_name' => 'own.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
        ])->save();

        $other = $otherProfile->resumes()->make();
        $other->forceFill([
            'path' => 'resumes/other.pdf',
            'original_name' => 'other.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
        ])->save();

        $this->assertSame([$resume->id], $user->resumes()->pluck('resumes.id')->all());
    }

    private function jobFor(Company $company, User $creator): Job
    {
        return Job::factory()
            ->create([
                'employer_id' => null,
                'company_id' => $company->id,
                'created_by' => $creator->id,
            ]);
    }
}