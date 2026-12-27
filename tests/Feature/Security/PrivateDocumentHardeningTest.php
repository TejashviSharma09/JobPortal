<?php

namespace Tests\Feature\Security;

use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToReadFile;
use Tests\TestCase;

class PrivateDocumentHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_private_storage_routes_are_disabled(): void
    {
        $this->assertFalse(config('filesystems.disks.local.serve'));
        $this->assertFalse(config('filesystems.disks.private.serve'));
        $this->assertSame([public_path('storage') => storage_path('app/public')], config('filesystems.links'));
        $this->get('/storage/cvs/sensitive.pdf')->assertNotFound();
    }

    public function test_download_rejects_cross_job_private_path_while_preserving_legacy_paths(): void
    {
        Storage::fake('private');
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $other = Job::factory()->create();
        $candidate = User::factory()->create();
        $application = JobApplication::factory()->for($job)->for($candidate)->create(['cv_path' => 'cvs/legacy.pdf']);
        Storage::disk('private')->put('cvs/legacy.pdf', 'legacy');
        $url = route('job-applications.cv.download', $application);
        $this->actingAs($owner)->get($url)->assertDownload("CV-{$application->id}.pdf")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach (['reports/recruitment/private.pdf', 'cvs/../reports/recruitment/private.pdf',
            "cvs/jobs/{$other->id}/".Str::uuid().'.pdf'] as $path) {
            $application->forceFill(['cv_path' => $path])->save();
            $this->get($url)->assertNotFound();
        }
        $application->forceFill(['cv_path' => 'cvs/missing.pdf'])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_unreadable_document_returns_503_before_streaming(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $application = JobApplication::factory()->for($job)->create(['cv_path' => 'cvs/legacy.pdf']);
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('exists')->with('cvs/legacy.pdf')->once()->andReturnTrue();
        $disk->shouldReceive('readStream')->with('cvs/legacy.pdf')->once()
            ->andThrow(UnableToReadFile::fromLocation('cvs/legacy.pdf'));
        Storage::shouldReceive('disk')->with('private')->once()->andReturn($disk);
        $this->actingAs($owner)->get(route('job-applications.cv.download', $application))->assertStatus(503);
    }

    public function test_pdf_validation_checks_actual_content_extension_and_size(): void
    {
        Storage::fake('private');
        $user = User::factory()->create();
        $job = Job::factory()->create();
        $temp = tempnam(sys_get_temp_dir(), 'jp-pdf-');
        try {
            file_put_contents($temp, 'not a PDF');
            $forged = new UploadedFile($temp, 'resume.pdf', 'application/pdf', null, true);
            $this->actingAs($user)->postJson(route('resumes.store'), ['resume' => $forged])
                ->assertUnprocessable()->assertJsonValidationErrors('resume');
            $this->postJson(route('job.application.store', $job), [
                'expected_salary' => 50000, 'cv' => $forged,
            ])->assertUnprocessable()->assertJsonValidationErrors('cv');

            $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
            file_put_contents($temp, $pdf);
            $wrongExtension = new UploadedFile($temp, 'resume.txt', 'text/plain', null, true);
            $this->postJson(route('resumes.store'), ['resume' => $wrongExtension])
                ->assertUnprocessable()->assertJsonValidationErrors('resume');
            $this->postJson(route('resumes.store'), ['resume' => UploadedFile::fake()->create('large.pdf', 2049, 'application/pdf')])
                ->assertUnprocessable()->assertJsonValidationErrors('resume');
            $this->assertDatabaseCount('resumes', 0);
            $this->assertDatabaseCount('job_applications', 0);
            $valid = new UploadedFile($temp, 'resume.pdf', 'application/pdf', null, true);
            $this->post(route('resumes.store'), ['resume' => $valid])->assertRedirect(route('candidate-profile.edit'));
            $resume = Resume::sole();
            $this->assertStringStartsWith("resumes/users/{$user->id}/", $resume->path);
            $this->assertSame('private', Storage::disk('private')->getVisibility($resume->path));
            $response = $this->get(route('resumes.show', $resume))->assertDownload("Resume-{$resume->id}.pdf");
            $this->assertSame($pdf, $response->streamedContent());
        } finally {
            @unlink($temp);
        }
    }
}
