<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PhaseFiveEntryGateTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user, string $password = 'password'): void
    {
        $this->post(route('auth.store'), [
            'email' => $user->email, 'password' => $password,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    private function logout(): void
    {
        $this->delete(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    private function createAndPublishJob(User $owner, string $name, string $title): Job
    {
        $this->login($owner);
        $this->post(route('employer.store'), ['company_name' => $name])
            ->assertRedirect()->assertSessionHasNoErrors();
        $company = Company::where('name', $name)->sole();
        $this->post(route('employer-job-post.store'), [
            'company_id' => $company->id, 'title' => $title,
            'location' => 'Jaipur', 'description' => 'Build backend applications',
            'salary' => 50000, 'experience' => 'senior', 'category' => 'IT',
        ])->assertRedirect(route('employer-job-post.index', ['company_id' => $company->id]));
        $job = $company->jobs()->sole();
        $this->assertSame(JobStatus::Draft, $job->status);
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->patch(route('employer-job-post.publish', $job))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(JobStatus::Published, $job->fresh()->status);
        $this->logout();

        return $job->fresh();
    }

    public function test_recruitment_workflow_from_registration_through_terminal_ats_states(): void
    {
        $this->withoutVite();
        Notification::fake();
        Storage::fake('private');

        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $jobA = $this->createAndPublishJob($ownerA, 'Gate Company A', 'Gate PHP Engineer');
        $jobB = $this->createAndPublishJob($ownerB, 'Gate Company B', 'Gate Data Engineer');

        // Real registration, verification and subsequent login for candidate A.
        $password = 'gate-test-password-123';
        $this->post(route('register.store'), [
            'name' => 'Gate Candidate A', 'email' => 'gate-candidate@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('verification.notice'));
        $candidateA = User::where('email', 'gate-candidate@example.test')->sole();
        $this->get(route('job.application.create', $jobA))->assertRedirect(route('verification.notice'));
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $candidateA->id, 'hash' => sha1($candidateA->email),
        ]))->assertRedirect();
        $this->assertTrue($candidateA->fresh()->hasVerifiedEmail());
        $this->logout();
        $this->login($candidateA->fresh(), $password);

        $search = $this->get(route('jobs.index', ['search' => 'Gate PHP Engineer']))->assertOk();
        $this->assertSame([$jobA->id], $search->viewData('jobs')->pluck('id')->all());
        $this->get(route('job.application.create', $jobA))->assertOk();

        // Saved resume selection creates an independent private CV snapshot.
        $this->post(route('resumes.store'), [
            'resume' => UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'),
        ])->assertRedirect(route('candidate-profile.edit'));
        $resume = $candidateA->resumes()->sole();
        $this->post(route('job.application.store', $jobA), [
            'resume_id' => $resume->id, 'expected_salary' => 65000,
        ])->assertRedirect(route('my-job-applications.index'));
        $applicationA = $candidateA->jobApplications()->sole();
        $this->assertNotSame($resume->path, $applicationA->cv_path);
        Storage::disk('private')->assertExists($applicationA->cv_path);
        $this->assertSame(Storage::disk('private')->get($resume->path), Storage::disk('private')->get($applicationA->cv_path));
        $this->postJson(route('job.application.store', $jobA), [
            'resume_id' => $resume->id, 'expected_salary' => 65000,
        ])->assertStatus(409);
        $this->get(route('my-job-applications.history', $applicationA))->assertOk()->assertSee('Applied');
        $this->logout();

        $candidateB = User::factory()->create();
        $this->login($candidateB);
        $this->postJson(route('job.application.store', $jobA), [
            'resume_id' => $resume->id, 'expected_salary' => 55000,
        ])->assertUnprocessable()->assertJsonValidationErrors('resume_id');
        $this->get(route('my-job-applications.history', $applicationA))->assertForbidden();
        $this->get(route('resumes.show', $resume))->assertForbidden();

        foreach ([$jobA, $jobB] as $job) {
            $this->post(route('job.application.store', $job), [
                'expected_salary' => 55000,
                'cv' => UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'),
            ])->assertRedirect(route('my-job-applications.index'));
        }
        $applicationB = $candidateB->jobApplications()->where('job_id', $jobA->id)->sole();
        $foreignApplication = $candidateB->jobApplications()->where('job_id', $jobB->id)->sole();
        $this->logout();

        // Both tenants may operate their own jobs, but cannot access each other's private records.
        $this->login($ownerB);
        $this->get(route('employer-job-post.applications', $jobB))->assertOk();
        $this->get(route('job-applications.cv.download', $foreignApplication))->assertDownload();
        $this->get(route('employer-job-post.applications', $jobA))->assertForbidden();
        $this->get(route('job-applications.cv.download', $applicationA))->assertForbidden();
        $this->patchJson(route('job-applications.status.update', $applicationA), [
            'expected_status' => 'applied', 'status' => 'under_review',
        ])->assertForbidden();
        $this->patch(route('employer-job-post.close', $jobA))->assertForbidden();
        $this->logout();

        $this->login($ownerA);
        $this->get(route('employer-job-post.applications', $jobB))->assertForbidden();
        $this->get(route('job-applications.cv.download', $foreignApplication))->assertForbidden();
        $this->patchJson(route('job-applications.status.update', $foreignApplication), [
            'expected_status' => 'applied', 'status' => 'rejected',
        ])->assertForbidden();
        $this->get(route('job-applications.cv.download', $applicationA))->assertDownload();
        $applicants = $this->get(route('employer-job-post.applications', $jobA))->assertOk();
        $this->assertEqualsCanonicalizing([$applicationA->id, $applicationB->id], $applicants->viewData('applications')->pluck('id')->all());
        foreach ([['applied', 'under_review'], ['under_review', 'shortlisted'], ['shortlisted', 'rejected']] as [$from, $to]) {
            $this->patch(route('job-applications.status.update', $applicationA), [
                'expected_status' => $from, 'status' => $to,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas('application_status_histories', [
                'job_application_id' => $applicationA->id, 'actor_id' => $ownerA->id,
                'from_status' => $from, 'to_status' => $to, 'source' => 'recruiter',
            ]);
        }
        $this->patch(route('employer-job-post.close', $jobA))->assertRedirect();
        $this->assertSame(JobStatus::Closed, $jobA->fresh()->status);
        $this->get(route('jobs.show', $jobA))->assertNotFound();
        $this->get(route('jobs.show', $jobB))->assertOk();
        $this->logout();

        // Closing the job does not erase application history or block withdrawal.
        $this->login($candidateB);
        $this->patch(route('my-job-applications.withdraw', $applicationB))->assertRedirect();
        $this->get(route('my-job-applications.history', $applicationB))->assertOk()->assertSee('Withdrawn');
        $this->get(route('my-job-applications.history', $applicationA))->assertForbidden();
        $this->assertSame(ApplicationStatus::Withdrawn, $applicationB->fresh()->status);
        Storage::disk('private')->assertExists($applicationB->cv_path);
        $this->logout();

        $this->login($ownerA);
        $this->get(route('job-applications.cv.download', $applicationB))->assertForbidden();
        $counts = $this->get(route('employer-job-post.index', ['company_id' => $jobA->company_id]))
            ->assertOk()->viewData('counts');
        $this->assertSame(2, $counts['applications']);
        $this->assertSame(1, $counts['statuses']['rejected']);
        $this->assertSame(1, $counts['statuses']['withdrawn']);
        $this->logout();
        $this->login($candidateA->fresh(), $password);
        $this->get(route('my-job-applications.history', $applicationA))->assertOk()
            ->assertSee('Rejected')->assertSee('Shortlisted')->assertDontSee($ownerA->name);
        $this->assertSame(ApplicationStatus::Rejected, $applicationA->fresh()->status);
        $this->assertSame(ApplicationStatus::Applied, $foreignApplication->fresh()->status);
        $this->assertCount(4, $applicationA->statusHistory()->get());
        $this->assertCount(2, $applicationB->statusHistory()->get());
        $this->assertDatabaseCount('job_applications', 3);
        $this->assertDatabaseCount('pending_cv_uploads', 0);
    }
}
