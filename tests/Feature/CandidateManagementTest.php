<?php

namespace Tests\Feature;

use App\Enums\CandidateVisibility;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Skill;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CandidateManagementTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, string $role, string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function education(): array
    {
        return ['institution' => 'Example University', 'qualification' => 'BSc', 'started_on' => '2018-01-01', 'ended_on' => '2021-01-01'];
    }

    public function test_history_crud_is_owner_scoped_and_validated(): void
    {
        $this->withoutVite();
        $actor = User::factory()->create();
        $foreign = CandidateProfile::factory()->create();
        $foreignEntry = $foreign->educations()->create($this->education());

        $this->actingAs($actor)->post(route('candidate-history.store', 'education'), $this->education() + [
            'candidate_profile_id' => $foreign->id,
        ])->assertRedirect(route('candidate-profile.edit'));
        $profile = $actor->candidateProfile()->sole();
        $entry = $profile->educations()->sole();
        $this->assertSame(CandidateVisibility::Private, $profile->visibility);

        $this->postJson(route('candidate-history.store', 'work'), [
            'employer' => 'Acme', 'title' => 'Developer', 'started_on' => '2022-01-01', 'ended_on' => '2021-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('ended_on');
        $this->post(route('candidate-history.store', 'work'), [
            'employer' => 'Acme', 'title' => 'Developer', 'started_on' => '2022-01-01', 'ended_on' => null,
        ])->assertRedirect();
        $work = $profile->workExperiences()->sole();
        $this->assertNull($work->ended_on);
        $this->get(route('candidate-profile.edit'))->assertOk()->assertSee('Example University')->assertSee('Acme');

        $this->patch(route('candidate-history.update', ['education', $entry->id]), array_replace($this->education(), [
            'qualification' => 'MSc', 'candidate_profile_id' => $foreign->id,
        ]))->assertRedirect();
        $this->assertSame('MSc', $entry->fresh()->qualification);
        $this->assertEquals($profile->id, $entry->fresh()->candidate_profile_id);
        $this->patch(route('candidate-history.update', ['education', $foreignEntry->id]), $this->education())->assertNotFound();
        $this->delete(route('candidate-history.destroy', ['education', $foreignEntry->id]))->assertNotFound();
        $this->assertModelExists($foreignEntry);
        $this->delete(route('candidate-history.destroy', ['education', $entry->id]))->assertRedirect();
        $this->delete(route('candidate-history.destroy', ['work', $work->id]))->assertRedirect();
        $this->assertModelMissing($entry);
        $this->assertModelMissing($work);
    }

    public function test_history_limit_and_verification_are_enforced(): void
    {
        $profile = CandidateProfile::factory()->create();
        for ($i = 0; $i < 20; $i++) {
            $profile->educations()->create($this->education());
        }

        $this->actingAs($profile->user)->postJson(route('candidate-history.store', 'education'), $this->education())
            ->assertUnprocessable()->assertJsonValidationErrors('history');
        $this->assertSame(20, $profile->educations()->count());

        $this->actingAs(User::factory()->unverified()->create())->post(route('candidate-history.store', 'education'), $this->education())
            ->assertRedirect(route('verification.notice'));
    }

    public function test_profile_visibility_is_opt_in_and_membership_checked_live(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $candidate = User::factory()->create(['email' => 'private-candidate@example.test']);
        $profile = $candidate->candidateProfile()->create(['headline' => 'Private specialist']);
        $profile->educations()->create($this->education());
        $this->actingAs($candidate)->post(route('resumes.store'), [
            'resume' => UploadedFile::fake()->create('confidential-resume.pdf', 30, 'application/pdf'),
        ])->assertRedirect();

        $company = Company::factory()->create();
        $recruiter = $this->member($company, 'recruiter');
        $viewer = $this->member($company, 'viewer');
        $suspended = $this->member($company, 'recruiter', 'suspended');
        $foreign = $this->member(Company::factory()->create(), 'recruiter');
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);
        JobApplication::factory()->for($job)->for($candidate, 'user')->create();
        $skill = Skill::factory()->create();
        $profile->skills()->attach($skill->id);
        $url = route('recruiter-candidates.show', [$company, $profile]);
        $queries = app(CompanyRecruitmentQueries::class);

        $this->actingAs($recruiter)->get($url)->assertForbidden();
        $this->get(route('employer-job-post.applications', $job))->assertOk()->assertDontSee('View candidate profile');
        $this->assertSame(0, $queries->applications($recruiter, $company, $skill->slug)->total());

        $this->actingAs($candidate)->patchJson(route('candidate-profile.update'), ['visibility' => 'public'])
            ->assertUnprocessable()->assertJsonValidationErrors('visibility');
        $this->patch(route('candidate-profile.update'), ['visibility' => 'recruiters'])->assertRedirect();
        $this->assertTrue(CandidateProfile::discoverable()->whereKey($profile->id)->exists());
        foreach ([$viewer, $suspended, $foreign, $candidate] as $denied) {
            $this->actingAs($denied)->get($url)->assertForbidden();
        }
        $this->actingAs($recruiter)->get($url)->assertOk()
            ->assertSee('Private specialist')->assertSee('Example University')
            ->assertDontSee($candidate->email)->assertDontSee('confidential-resume.pdf');
        $this->get(route('employer-job-post.applications', $job))->assertOk()->assertSee('View candidate profile');
        $this->assertSame(1, $queries->applications($recruiter, $company, $skill->slug)->total());

        $this->actingAs($candidate)->patch(route('candidate-profile.update'), ['visibility' => 'private'])->assertRedirect();
        $this->actingAs($recruiter)->get($url)->assertForbidden();
        $this->assertSame(0, $queries->applications($recruiter, $company, $skill->slug)->total());

        $this->actingAs($candidate)->patch(route('candidate-profile.update'), ['visibility' => 'recruiters'])->assertRedirect();
        $company->memberships()->where('user_id', $recruiter->id)->update(['status' => 'suspended']);
        $this->actingAs($recruiter)->get($url)->assertForbidden();
    }

    public function test_saved_jobs_are_idempotent_private_and_removable_when_archived(): void
    {
        $this->withoutVite();
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $job = Job::factory()->create(['title' => 'Bookmarkable developer role']);
        $draft = Job::factory()->draft()->create();
        $expired = Job::factory()->create(['expires_at' => now()->subMinute()]);

        $this->actingAs($actor)->get(route('jobs.show', $job))->assertOk()->assertSee('Save job');
        $url = route('saved-jobs.store', $job);
        $this->post($url, ['user_id' => $other->id, 'job_id' => $draft->id])->assertRedirect(route('saved-jobs.index'));
        $this->post($url)->assertRedirect();
        $this->assertDatabaseCount('saved_jobs', 1);
        $this->assertDatabaseHas('saved_jobs', ['user_id' => $actor->id, 'job_id' => $job->id]);
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('Remove saved job');
        $this->post(route('saved-jobs.store', $draft))->assertNotFound();
        $this->post(route('saved-jobs.store', $expired))->assertNotFound();
        $this->get(route('saved-jobs.index'))->assertOk()->assertSee($job->title);

        $this->actingAs($other)->get(route('saved-jobs.index'))->assertOk()->assertDontSee($job->title);
        $this->delete(route('saved-jobs.destroy', $job->id))->assertRedirect();
        $this->assertDatabaseCount('saved_jobs', 1);

        $job->delete();
        $this->actingAs($actor)->get(route('saved-jobs.index'))->assertOk()
            ->assertSee('This job is no longer available.')->assertDontSee($job->title);
        $this->delete(route('saved-jobs.destroy', $job->id))->assertRedirect();
        $this->delete(route('saved-jobs.destroy', $job->id))->assertRedirect();
        $this->assertDatabaseCount('saved_jobs', 0);
    }

    public function test_saved_job_pagination_and_verified_access(): void
    {
        $this->withoutVite();
        $actor = User::factory()->create();
        $jobs = Job::factory()->count(16)->create();
        $this->get(route('saved-jobs.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('saved-jobs.store', $jobs->first()))->assertRedirect(route('verification.notice'));
        $this->actingAs($actor);
        foreach ($jobs as $job) {
            $this->post(route('saved-jobs.store', $job))->assertRedirect();
        }
        $page = $this->get(route('saved-jobs.index'))->assertOk()->viewData('savedJobs');
        $this->assertSame(15, $page->count());
        $this->assertSame(16, $page->total());
        $next = $this->get($page->nextPageUrl())->assertOk()->viewData('savedJobs');
        $this->assertSame([$jobs->first()->id], $next->pluck('job_id')->all());
    }

    public function test_multiple_private_resumes_and_own_application_history_are_preserved(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $candidate = User::factory()->create();
        $this->actingAs($candidate);
        foreach (['first.pdf', 'second.pdf'] as $name) {
            $this->post(route('resumes.store'), [
                'resume' => UploadedFile::fake()->create($name, 30, 'application/pdf'),
            ])->assertRedirect();
        }
        $resumes = $candidate->resumes()->get();
        $this->assertCount(2, $resumes);
        $this->assertNotSame($resumes[0]->path, $resumes[1]->path);
        $this->get(route('candidate-profile.edit'))->assertOk()->assertSee('first.pdf')->assertSee('second.pdf');

        $application = JobApplication::factory()->for($candidate, 'user')->create();
        $this->get(route('my-job-applications.history', $application))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('my-job-applications.history', $application))->assertForbidden();
        $this->get(route('resumes.show', $resumes[0]))->assertForbidden();
    }
}
