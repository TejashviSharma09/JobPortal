<?php

namespace Tests\Feature\Security;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantRbacTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, string $role = 'recruiter', string $status = 'active', ?User $user = null): User
    {
        $user ??= User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function payload(Company $company, array $extra = []): array
    {
        return array_merge([
            'company_id' => $company->id, 'title' => 'Backend Engineer',
            'location' => 'Jaipur', 'salary' => 50000, 'description' => 'Develop applications',
            'experience' => 'senior', 'category' => 'IT',
        ], $extra);
    }

    private function job(Company $company, array $extra = []): Job
    {
        return Job::factory()->create(array_merge([
            'company_id' => $company->id, 'employer_id' => null,
        ], $extra));
    }

    public function test_company_role_and_status_matrix(): void
    {
        $company = Company::factory()->create();
        $job = $this->job($company);
        $application = JobApplication::factory()->for($job)->create(['cv_path' => 'cvs/test.pdf']);

        foreach (MembershipRole::cases() as $role) {
            foreach (MembershipStatus::cases() as $status) {
                $actor = $this->member($company, $role->value, $status->value);
                $gate = Gate::forUser($actor);
                $active = $status === MembershipStatus::Active;
                $recruit = $active && in_array($role, [MembershipRole::Owner, MembershipRole::Admin, MembershipRole::Recruiter], true);
                $manage = $active && in_array($role, [MembershipRole::Owner, MembershipRole::Admin], true);

                $this->assertSame($recruit, $gate->allows('viewRecruitment', $company));
                $this->assertSame($recruit, $gate->allows('create', [Job::class, $company]));
                $this->assertSame($recruit, $gate->allows('viewApplications', $job));
                $this->assertSame($recruit, $gate->allows('downloadCv', $application));
                $this->assertSame($manage, $gate->allows('manageRecruiters', $company));
                $this->assertSame($active && $role === MembershipRole::Owner, $gate->allows('manageOwnership', $company));
                $this->assertFalse($gate->allows('access-platform-admin'));
                $this->assertFalse($gate->allows('forceDelete', $job));
            }
        }

        $unverified = $this->member($company, 'owner', 'active', User::factory()->unverified()->create());
        $gate = Gate::forUser($unverified);
        $this->assertFalse($gate->allows('viewRecruitment', $company));
        $this->assertFalse($gate->allows('manageRecruiters', $company));
        $this->assertFalse($gate->allows('viewAnyEmployer', Job::class));
        $this->assertFalse($gate->allows('viewAny', JobApplication::class));
        $this->assertFalse($gate->allows('downloadCv', $application));
    }

    public function test_unverified_membership_cannot_select_company_using_service(): void
    {
        $company = Company::factory()->create();
        $actor = $this->member($company, 'owner', 'active', User::factory()->unverified()->create());

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(CompanyRecruitmentQueries::class)->selectCompany($actor);
    }

    public function test_two_companies_and_multiple_recruiters_operate_independently(): void
    {
        $this->withoutVite();
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $first = $this->member($a);
        $second = $this->member($a, 'admin');
        $owner = $this->member($b, 'owner');

        $this->actingAs($first)->post(route('employer-job-post.store'), $this->payload($a, [
            'title' => 'Company A opening', 'created_by' => $owner->id, 'employer_id' => 999,
        ]))->assertRedirect(route('employer-job-post.index', ['company_id' => $a->id]));
        $job = Job::where('title', 'Company A opening')->sole();
        $this->assertSame($first->id, $job->created_by);
        $this->assertNull($job->employer_id);

        $this->actingAs($owner)->post(route('employer-job-post.store'), $this->payload($b, [
            'title' => 'Company B opening',
        ]))->assertRedirect(route('employer-job-post.index', ['company_id' => $b->id]));
        $other = Job::where('title', 'Company B opening')->sole();

        $this->get(route('employer-job-post.index', ['company_id' => $b->id]))
            ->assertOk()->assertSee($other->title)->assertDontSee($job->title);

        // Authorization follows company membership, not original creator.
        $this->actingAs($second)->get(route('employer-job-post.edit', $job))->assertOk();
        $this->put(route('employer-job-post.update', $job), $this->payload($a, [
            'title' => 'Updated opening', 'created_by' => $owner->id,
        ]))->assertRedirect();
        $this->assertSame($first->id, $job->fresh()->created_by);
        $this->assertSame('Updated opening', $job->fresh()->title);
        $this->delete(route('employer-job-post.destroy', $job))->assertRedirect();
        $this->assertSoftDeleted($job);
        $this->actingAs($first)->patch(route('employer-job-post.restore', $job))->assertRedirect();
        $this->assertNotSoftDeleted($job);
        $this->assertNotSoftDeleted($other);
    }

    public function test_cross_company_routes_and_private_records_fail_closed(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $actor = $this->member($a, 'owner');
        $other = $this->member($b);
        $job = $this->job($b);
        $archived = $this->job($b);
        $archived->delete();
        $cv = JobApplication::factory()->for($archived)->create(['cv_path' => 'cvs/foreign.pdf']);
        Storage::disk('private')->put($cv->cv_path, 'private');

        $this->actingAs($actor);
        $this->get(route('employer-job-post.index', ['company_id' => $b->id]))->assertForbidden();
        $this->get(route('employer-job-post.create', ['company_id' => $b->id]))->assertForbidden();
        $this->post(route('employer-job-post.store'), $this->payload($b))->assertForbidden();
        $this->get(route('employer-job-post.edit', $job))->assertForbidden();
        $this->put(route('employer-job-post.update', $job), $this->payload($b))->assertForbidden();
        $this->delete(route('employer-job-post.destroy', $job))->assertForbidden();
        $this->patch(route('employer-job-post.restore', $archived))->assertForbidden();
        $this->get(route('employer-job-post.applications', $archived))->assertForbidden();
        $this->get(route('job-applications.cv.download', $cv))->assertForbidden();
        $this->assertNotSoftDeleted($job);
        $this->assertSoftDeleted($archived);
        $this->assertModelExists($cv);
        Storage::disk('private')->assertExists($cv->cv_path);

        $this->actingAs($other)->get(route('employer-job-post.applications', $archived))->assertOk();
        $this->get(route('job-applications.cv.download', $cv))->assertDownload();

        // Revocation must take effect without logout or tenant reselection.
        DB::table('company_memberships')->where('company_id', $b->id)->where('user_id', $other->id)
            ->update(['status' => 'suspended']);
        $this->get(route('employer-job-post.index', ['company_id' => $b->id]))->assertForbidden();
        $this->get(route('employer-job-post.applications', $archived))->assertForbidden();
        $this->get(route('job-applications.cv.download', $cv))->assertForbidden();
        $this->patch(route('employer-job-post.restore', $archived))->assertForbidden();
    }

    public function test_candidate_cannot_spoof_profile_or_application_ownership(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $company = Company::factory()->create();
        $candidate = User::factory()->create();
        $other = $this->member($company, 'owner');
        $job = $this->job($company);
        $otherJob = $this->job($company);
        $foreign = JobApplication::factory()->for($otherJob)->for($other)->create(['cv_path' => 'cvs/foreign.pdf']);

        $this->actingAs($candidate)->patch(route('profile.update'), [
            'name' => 'Updated Candidate', 'email' => $candidate->email, 'user_id' => $other->id,
            'company_id' => $company->id, 'role' => 'owner', 'is_platform_admin' => true,
        ])->assertRedirect();
        $this->assertSame('Updated Candidate', $candidate->fresh()->name);
        $this->assertFalse($candidate->fresh()->is_platform_admin);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $candidate->id]);

        $this->post(route('job.application.store', $job), [
            'expected_salary' => 50000, 'cv' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
            'user_id' => $other->id, 'job_id' => $otherJob->id, 'cv_path' => $foreign->cv_path,
        ])->assertRedirect(route('my-job-applications.index'));
        $own = JobApplication::where('user_id', $candidate->id)->sole();
        $this->assertSame($job->id, $own->job_id);
        $this->assertNotSame($foreign->cv_path, $own->cv_path);
        Storage::disk('private')->assertExists($own->cv_path);

        $list = $this->get(route('my-job-applications.index'))->assertOk()->viewData('applications');
        $this->assertSame([$own->id], $list->pluck('id')->all());
        $this->delete(route('my-job-applications.destroy', $foreign))->assertForbidden();
        $this->get(route('job-applications.cv.download', $foreign))->assertForbidden();
        $this->get(route('employer-job-post.applications', $job))->assertForbidden();
        $this->delete(route('my-job-applications.destroy', $own))->assertRedirect();
        $this->assertSame('withdrawn', $own->fresh()->status->value);
        $this->assertModelExists($foreign);
    }

    public function test_unresolved_job_does_not_expose_details_in_candidate_history(): void
    {
        $this->withoutVite();
        $candidate = User::factory()->create();
        $job = Job::factory()->create([
            'company_id' => null, 'employer_id' => null, 'title' => 'Hidden unresolved job',
        ]);
        $application = JobApplication::factory()->for($job)->for($candidate)->create();

        $this->actingAs($candidate)->get(route('my-job-applications.index'))
            ->assertOk()->assertSee('Your application is preserved.')->assertDontSee($job->title);
        $this->assertModelExists($application);
        $this->delete(route('my-job-applications.destroy', $application))->assertRedirect();
        $this->assertSame('withdrawn', $application->fresh()->status->value);
    }

    public function test_company_query_service_checks_actor_even_without_http_middleware(): void
    {
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $actor = $this->member($a, 'admin');
        $own = $this->job($a);
        $foreign = $this->job($b);
        $ownApplication = JobApplication::factory()->for($own)->create();
        JobApplication::factory()->for($foreign)->create();
        $queries = app(CompanyRecruitmentQueries::class);

        $this->assertSame([$own->id], $queries->jobs($actor, $a)->pluck('id')->all());
        $this->assertSame([$ownApplication->id], $queries->applications($actor, $a)->pluck('id')->all());

        foreach ([
            fn () => $queries->jobs($actor, $b),
            fn () => $queries->applications($actor, $b),
            fn () => $queries->jobApplications($actor, $foreign),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Company query accepted a foreign resource.');
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                $this->assertTrue($e->response()->denied());
            }
        }
    }

    public function test_platform_admin_is_explicit_revocable_and_not_a_tenant_bypass(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $actor = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $job = $this->job($company);
        $cv = JobApplication::factory()->for($job)->create(['cv_path' => 'cvs/private.pdf']);

        $this->assertFalse($actor->fresh()->is_platform_admin);
        $this->get(route('platform-admin.index'))->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('platform-admin.index'))->assertForbidden();
        $this->artisan('users:platform-admin', ['user' => $unverified->id, '--apply' => true])->assertFailed();
        $this->artisan('users:platform-admin', ['user' => $actor->id])->assertSuccessful();
        $this->assertFalse($actor->fresh()->is_platform_admin);
        $this->actingAs($actor)->get(route('platform-admin.index'))->assertForbidden();

        $this->artisan('users:platform-admin', ['user' => $actor->id, '--apply' => true])->assertSuccessful();
        $this->get(route('platform-admin.index'))->assertOk()->assertViewHas('companyCount', 1);
        $this->get(route('employer-job-post.applications', $job))->assertForbidden();
        $this->get(route('job-applications.cv.download', $cv))->assertForbidden();
        $this->delete(route('employer-job-post.destroy', $job))->assertForbidden();

        $this->artisan('users:platform-admin', ['user' => $actor->id, '--revoke' => true, '--apply' => true])->assertSuccessful();
        $this->get(route('platform-admin.index'))->assertForbidden();
    }
}