<?php

namespace Tests\Feature;

use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\Skill;
use App\Models\User;
use App\Services\CvStorageService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_one_application_per_job_and_candidate(): void
    {
        $job = Job::factory()->create();
        $user = User::factory()->create();
        JobApplication::factory()->for($job)->for($user)->create();
        JobApplication::factory()->for($job)->create();
        JobApplication::factory()->for($user)->create();
        $this->assertDatabaseCount('job_applications', 3);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('job_applications')->insert([
            'job_id' => $job->id, 'user_id' => $user->id, 'expected_salary' => 50000,
        ]);
    }

    public function test_duplicate_submit_after_precheck_cleans_losing_upload(): void
    {
        Storage::fake('private');
        $job = Job::factory()->create();
        $candidate = User::factory()->create();

        // Simulate the winner during upload, before the losing transaction
        // begins. A creating hook inside that transaction would roll back both.
        // This is deterministic, not a real concurrent-session test.
        $this->partialMock(CvStorageService::class, function ($mock) use ($job, $candidate) {
            $mock->shouldReceive('upload')->once()->andReturnUsing(function ($file, $jobId) use ($job, $candidate) {
                $path = (new CvStorageService())->upload($file, $jobId);
                DB::table('job_applications')->insert([
                    'job_id' => $job->id, 'user_id' => $candidate->id,
                    'expected_salary' => 50000,
                ]);

                return $path;
            });
        });

        $this->actingAs($candidate)->post(route('job.application.store', $job), [
            'expected_salary' => 50000,
            'cv' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('my-job-applications.index'))->assertSessionHas('error');

        $this->assertDatabaseCount('job_applications', 1);
        $this->assertEmpty(Storage::disk('private')->allFiles('cvs'));
    }

    public function test_legacy_owner_is_unique_but_unknown_owners_remain_nullable(): void
    {
        $user = User::factory()->create();
        Employer::factory()->for($user)->create();
        Employer::factory()->count(2)->create(['user_id' => null]);
        $this->assertDatabaseCount('employers', 3);

        $this->expectException(UniqueConstraintViolationException::class);
        Employer::factory()->for($user)->create();
    }

    public function test_application_blocks_hard_job_deletion(): void
    {
        $application = JobApplication::factory()->create();
        $job = $application->job;
        $job->delete();
        $this->assertSoftDeleted($job);
        $this->assertDatabaseHas('job_applications', ['id' => $application->id]);

        $this->expectException(QueryException::class);
        $job->forceDelete();
    }

    public function test_application_blocks_user_deletion(): void
    {
        $application = JobApplication::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $application->user_id)->delete();
    }

    public function test_company_membership_blocks_company_deletion(): void
    {
        $company = Company::factory()->create();
        $company->users()->attach(User::factory()->create()->id, ['role' => 'owner', 'status' => 'active']);

        $this->expectException(QueryException::class);
        $company->delete();
    }

    public function test_missing_membership_parent_is_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('company_memberships')->insert([
            'company_id' => 99999, 'user_id' => User::factory()->create()->id,
            'role' => 'recruiter', 'status' => 'active',
        ]);
    }

    public function test_pure_candidate_skill_links_cascade_on_profile_deletion(): void
    {
        $profile = CandidateProfile::factory()->create();
        $skill = Skill::factory()->create();
        $profile->skills()->attach($skill->id);
        $profile->delete();

        $this->assertDatabaseCount('candidate_skills', 0);
        $this->assertModelExists($skill);
    }

    public function test_profile_with_resume_cannot_be_deleted(): void
    {
        $resume = Resume::factory()->create();

        $this->expectException(QueryException::class);
        $resume->candidateProfile->delete();
    }

    public function test_audit_detects_cross_candidate_resume_reference(): void
    {
        $application = JobApplication::factory()->create();
        $resume = Resume::factory()->create();

        $this->artisan('jobs:audit-integrity')->assertSuccessful();

        DB::table('job_applications')->where('id', $application->id)->update(['resume_id' => $resume->id]);
        $this->artisan('jobs:audit-integrity')->assertFailed();
        $this->assertDatabaseHas('job_applications', ['id' => $application->id, 'resume_id' => $resume->id]);
    }

    public function test_small_volume_seed_is_consistent_with_database_constraints(): void
    {
        $this->artisan('jobs:seed-volume', [
            '--companies' => 2, '--candidates' => 5, '--jobs' => 10,
            '--applications-per-candidate' => 3, '--confirm' => true,
        ])->assertSuccessful();

        $this->assertDatabaseCount('companies', 2);
        $this->assertDatabaseCount('company_memberships', 6);
        $this->assertDatabaseCount('candidate_profiles', 5);
        $this->assertDatabaseCount('candidate_skills', 15);
        $this->assertDatabaseCount('job_listings', 10);
        $this->assertDatabaseCount('job_applications', 15);
        $this->assertSame(1, Job::onlyTrashed()->count());
        $this->artisan('jobs:audit-integrity')->assertSuccessful();
    }

    public function test_volume_seed_requires_explicit_confirmation(): void
    {
        $this->artisan('jobs:seed-volume')->assertFailed();
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_duplicate_preflight_preserves_legacy_rows(): void
    {
        // MySQL DDL implicitly commits; never run migration DDL inside its RefreshDatabase transaction.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite transactional migration test; verify MySQL rollout on a disposable clone.');
        }

        $migration = require database_path('migrations/2026_12_22_173801_enforce_unique_job_applications.php');
        $application = JobApplication::factory()->create();
        $migration->down();
        $duplicateId = DB::table('job_applications')->insertGetId([
            'job_id' => $application->job_id, 'user_id' => $application->user_id, 'expected_salary' => 60000,
        ]);

        try {
            $this->artisan('jobs:audit-integrity')->assertFailed();
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Duplicate applications exist');
            $migration->up();
        } finally {
            $this->assertDatabaseCount('job_applications', 2);
            DB::table('job_applications')->where('id', $duplicateId)->delete();
            $migration->up();
        }
    }
}