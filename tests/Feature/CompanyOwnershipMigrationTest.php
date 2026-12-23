<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyOwnershipMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function legacyEmployer(?User $owner, string $name): Employer
    {
        $id = DB::table('employers')->insertGetId(['user_id' => $owner?->id, 'company_name' => $name]);
        return Employer::findOrFail($id);
    }

    private function member(Company $company, User $user, string $role = 'recruiter', string $status = 'active'): void
    {
        $company->users()->attach($user->id, compact('role', 'status'));
    }

    public function test_dry_run_then_idempotent_backfill_preserves_archived_jobs_and_applications(): void
    {
        $owner = User::factory()->create();
        $employer = $this->legacyEmployer($owner, 'Legacy Company');
        $job = Job::factory()->for($employer)->create(['category' => 'IT']);
        DB::table('job_listings')->where('id', $job->id)->update(['created_by' => null]);
        $application = JobApplication::factory()->for($job)->create();
        $job->delete();
        $archivedAt = $job->fresh()->deleted_at;
        $updatedAt = $job->fresh()->updated_at;

        $this->artisan('jobs:migrate-company-ownership')->assertSuccessful();
        $this->assertDatabaseCount('companies', 0);
        $this->assertNull($employer->fresh()->company_id);

        $this->artisan('jobs:migrate-company-ownership', ['--apply' => true])->assertSuccessful();
        $companyId = $employer->fresh()->company_id;
        $this->assertNotNull($companyId);
        $this->assertDatabaseHas('company_memberships', [
            'company_id' => $companyId, 'user_id' => $owner->id, 'role' => 'owner', 'status' => 'active',
        ]);
        $this->assertDatabaseHas('job_listings', [
            'id' => $job->id, 'company_id' => $companyId, 'created_by' => $owner->id, 'employer_id' => $employer->id,
        ]);
        $this->assertNotNull($job->fresh()->category_id);
        $this->assertNull($job->fresh()->currency);
        $this->assertNull($job->fresh()->salary_period);
        $this->assertEquals($archivedAt, $job->fresh()->deleted_at);
        $this->assertEquals($updatedAt, $job->fresh()->updated_at);
        $this->assertModelExists($application);

        $this->artisan('jobs:migrate-company-ownership', ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('company_memberships', 1);

        $this->actingAs($owner)->patch(route('employer-job-post.restore', $job))
            ->assertRedirect(route('employer-job-post.index', ['company_id' => $companyId]));
        $this->assertNotSoftDeleted($job);
    }

    public function test_ambiguous_existing_company_and_ownerless_records_fail_closed(): void
    {
        $owner = User::factory()->create();
        $company = Company::factory()->create(['name' => 'Same Name']);
        $otherOwner = User::factory()->create();
        $this->member($company, $otherOwner, 'owner');
        $employer = $this->legacyEmployer($owner, 'Same Name');
        $ownerless = $this->legacyEmployer(null, 'No owner');
        $job = Job::factory()->for($employer)->create();
        $conflict = Job::factory()->for($ownerless)->create(['company_id' => $company->id]);
        $application = JobApplication::factory()->for($conflict)->create(['cv_path' => 'cvs/legacy.pdf']);

        $this->artisan('jobs:migrate-company-ownership', ['--apply' => true])->assertFailed();
        $this->artisan('jobs:migrate-company-ownership', [
            '--apply' => true, '--employer' => $employer->id, '--company' => $company->id,
        ])->assertFailed();

        $this->assertNull($employer->fresh()->company_id);
        $this->assertNull($ownerless->fresh()->company_id);
        $this->assertDatabaseCount('companies', 1);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->get(route('jobs.show', $conflict))->assertNotFound();
        $this->actingAs($otherOwner)->get(route('job-applications.cv.download', $application))->assertForbidden();
        $this->get(route('employer-job-post.applications', $conflict))->assertForbidden();

        $this->artisan('jobs:migrate-company-ownership', [
            '--apply' => true, '--employer' => $employer->id, '--new-company' => true,
        ])->assertSuccessful();
        $this->assertNotSame($company->id, $employer->fresh()->company_id);
    }

    public function test_existing_company_is_reused_only_with_active_owner_and_preserves_creator(): void
    {
        $owner = User::factory()->create();
        $creator = User::factory()->create();
        $company = Company::factory()->create();
        $this->member($company, $owner, 'owner');
        $this->member($company, $creator);
        $employer = $this->legacyEmployer($owner, 'Legacy');
        $job = Job::factory()->for($employer)->create(['company_id' => $company->id, 'created_by' => $creator->id]);

        $this->artisan('jobs:migrate-company-ownership', ['--apply' => true])->assertSuccessful();
        $this->assertSame($company->id, $employer->fresh()->company_id);
        $this->assertSame($creator->id, $job->fresh()->created_by);
        $this->assertDatabaseCount('companies', 1);
    }

    public function test_company_selection_and_company_only_job_creation(): void
    {
        $this->withoutVite();
        $recruiter = User::factory()->create();
        $a = Company::factory()->create(['name' => 'Company A']);
        $b = Company::factory()->create(['name' => 'Company B']);
        $foreign = Company::factory()->create();
        $this->member($a, $recruiter);
        $this->member($b, $recruiter);
        $this->actingAs($recruiter);

        $this->get(route('employer-job-post.index'))->assertRedirect(route('recruiting-companies.index'));
        $this->get(route('recruiting-companies.index'))->assertOk()->assertSee($a->name)->assertSee($b->name);
        $this->get(route('employer-job-post.index', ['company_id' => $foreign->id]))->assertForbidden();

        $payload = ['title' => 'PHP Developer', 'location' => 'Jaipur', 'salary' => 50000,
            'description' => 'Job description', 'experience' => 'senior', 'category' => 'IT',
            'currency' => 'INR', 'salary_period' => 'monthly', 'salary_max' => '75000.50'];

        $this->post(route('employer-job-post.store'), $payload)->assertForbidden();
        $this->post(route('employer-job-post.store'), $payload + ['company_id' => $foreign->id])->assertForbidden();
        $this->post(route('employer-job-post.store'), $payload + [
            'company_id' => $a->id, 'created_by' => 999, 'employer_id' => 999, 'role' => 'owner',
        ])->assertRedirect(route('employer-job-post.index', ['company_id' => $a->id]));

        $job = Job::where('title', 'PHP Developer')->firstOrFail();
        $this->assertSame($a->id, $job->company_id);
        $this->assertSame($recruiter->id, $job->created_by);
        $this->assertNull($job->employer_id);
        $this->assertSame('75000.50', $job->salary_max);
        $this->assertSame('INR', $job->currency);
        $this->assertNotNull($job->category_id);
        $this->get(route('employer-job-post.index', ['company_id' => $a->id]))->assertOk()->assertSee($job->title);
        $this->get(route('employer-job-post.index', ['company_id' => $b->id]))->assertOk()->assertDontSee($job->title);
        $this->put(route('employer-job-post.update', $job), ['company_id' => $b->id] + $payload)->assertForbidden();
        $this->assertSame($a->id, $job->fresh()->company_id);
    }

    public function test_recruiters_can_access_company_jobs_and_cv_but_not_foreign_or_revoked_members(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $recruiter = User::factory()->create();
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $this->member($company, $recruiter);
        $own = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null, 'created_by' => $recruiter->id]);
        $foreign = Job::factory()->create(['company_id' => $other->id, 'employer_id' => null]);
        $cv = JobApplication::factory()->for($own)->create(['cv_path' => 'cvs/own.pdf']);
        $otherCv = JobApplication::factory()->for($foreign)->create(['cv_path' => 'cvs/other.pdf']);
        Storage::disk('private')->put('cvs/own.pdf', 'own');
        Storage::disk('private')->put('cvs/other.pdf', 'other');

        $this->actingAs($recruiter)->get(route('employer-job-post.applications', $own))->assertOk();
        $this->get(route('job-applications.cv.download', $cv))->assertDownload();
        $this->get(route('employer-job-post.applications', $foreign))->assertForbidden();
        $this->get(route('job-applications.cv.download', $otherCv))->assertForbidden();
        $this->delete(route('employer-job-post.destroy', $foreign))->assertForbidden();
        $this->assertNotSoftDeleted($foreign);

        DB::table('company_memberships')->where('company_id', $company->id)->where('user_id', $recruiter->id)->update(['status' => 'suspended']);
        $this->get(route('employer-job-post.applications', $own))->assertForbidden();
        $this->get(route('job-applications.cv.download', $cv))->assertForbidden();
        $this->delete(route('employer-job-post.destroy', $own))->assertForbidden();
    }

    public function test_company_creation_only_grants_owner_of_new_company(): void
    {
        $owner = User::factory()->create();
        $existing = Company::factory()->create(['name' => 'Same Name']);
        $this->actingAs($owner)->post(route('employer.store'), [
            'company_name' => 'Same Name', 'company_id' => $existing->id, 'role' => 'admin',
        ])->assertRedirect();

        $new = Company::where('id', '!=', $existing->id)->firstOrFail();
        $this->assertDatabaseHas('company_memberships', ['company_id' => $new->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $this->assertDatabaseMissing('company_memberships', ['company_id' => $existing->id, 'user_id' => $owner->id]);
        $this->assertDatabaseCount('employers', 0);
    }
}