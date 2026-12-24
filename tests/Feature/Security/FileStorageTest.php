<?php

namespace Tests\Feature\Security;

use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class FileStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_cv_upload_and_download_authorization(): void
    {
        Storage::fake('private');

        $owner = User::factory()->create();

        $job = Job::factory()
            ->for(Employer::factory()->for($owner))
            ->create();

        $applicant = User::factory()->create();

        $this->actingAs($applicant)
            ->post(route('job.application.store', $job), [
                'expected_salary' => 50000,
                'cv' => UploadedFile::fake()
                    ->create('resume.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('my-job-applications.index'));

        $application = JobApplication::sole();

        Storage::disk('private')
            ->assertExists($application->cv_path);

        $url = route('job-applications.cv.download', $application);

        $this->actingAs($owner)
            ->get($url)
            ->assertDownload("CV-{$application->id}.pdf");

        $this->actingAs(User::factory()->create())
            ->get($url)
            ->assertForbidden();
    }

    public function test_cv_is_cleaned_up_when_insert_fails(): void
    {
        Storage::fake('private');

        $job = Job::factory()
            ->for(Employer::factory()->for(User::factory()))
            ->create();

        JobApplication::creating(function () {
            throw new RuntimeException('Simulated database failure');
        });

        $this->actingAs(User::factory()->create())
            ->post(route('job.application.store', $job), [
                'expected_salary' => 50000,
                'cv' => UploadedFile::fake()
                    ->create('resume.pdf', 100, 'application/pdf'),
            ])
            ->assertServerError();

        $this->assertDatabaseCount('job_applications', 0);

        $this->assertEmpty(
            Storage::disk('private')->allFiles('cvs')
        );
    }

    public function test_application_withdrawal_preserves_private_cv(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();

        $job = Job::factory()
            ->for(Employer::factory()->for(User::factory()))
            ->create();

        $application = JobApplication::factory()
            ->for($job)
            ->for($user)
            ->create([
                'cv_path' => 'cvs/resume.pdf',
            ]);

        Storage::disk('private')->put(
            $application->cv_path,
            'Test content'
        );

        $this->actingAs($user)
            ->delete(route(
                'my-job-applications.destroy',
                $application
            ))
            ->assertRedirect();

        $this->assertSame('withdrawn', $application->fresh()->status->value);

        Storage::disk('private')
            ->assertExists($application->cv_path);
    }
    
}
