<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Enums\ExperienceLevel;
use App\Enums\SalaryPeriod;
use App\Enums\WorkArrangement;
use App\Models\Company;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class ModelInternalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_casts_dirty_tracking_and_hydration(): void
    {
        $job = $this->job();
        $job->forceFill([
            'experience' => ExperienceLevel::Senior,
            'salary_min' => '42000.50',
            'salary_max' => '61000.00',
            'currency' => ' inr ',
            'salary_period' => SalaryPeriod::Monthly,
            'employment_type' => EmploymentType::FullTime,
            'work_arrangement' => WorkArrangement::Hybrid,
        ])->save();

        $job->refresh();
        $this->assertSame(ExperienceLevel::Senior, $job->experience);
        $this->assertSame('senior', $job->getRawOriginal('experience'));
        $this->assertSame('42000.50', $job->salary_min);
        $this->assertSame('INR', $job->currency);
        $this->assertSame(SalaryPeriod::Monthly, $job->salary_period);
        $this->assertSame(EmploymentType::FullTime, $job->employment_type);
        $this->assertSame(WorkArrangement::Hybrid, $job->work_arrangement);
        $this->assertSame('senior', $job->toArray()['experience']);
        $this->assertTrue($job->isClean());

        $job->experience = ExperienceLevel::Entry;
        $this->assertTrue($job->isDirty('experience'));
        $this->assertSame(ExperienceLevel::Senior, $job->getOriginal('experience'));
        $this->assertSame('senior', $job->getRawOriginal('experience'));
        $job->save();

        $this->assertTrue($job->wasChanged('experience'));
        $this->assertSame('entry', $job->getChanges()['experience']);
        $this->assertTrue($job->isClean());
        $this->assertTrue(Job::forExperience(ExperienceLevel::Entry)->whereKey($job->id)->exists());
        $this->assertFalse(Job::forExperience('senior')->whereKey($job->id)->exists());
    }

    public function test_currency_cast_rejects_malformed_values(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $job = new Job();
        $job->currency = '1234';
    }

    public function test_location_mutator_and_accessor(): void
    {
        $location = Location::create([
            'country_code' => ' in ',
            'region' => 'Rajasthan',
            'city' => 'Jaipur',
        ]);

        $this->assertSame('IN', $location->fresh()->country_code);
        $this->assertSame('Jaipur, Rajasthan, IN', $location->display_name);
    }

    public function test_password_cast_serialization_and_email_update_event(): void
    {
        $user = User::factory()->create();
        $user->password = 'new-test-password';
        $user->avatar_path = 'avatars/1/example';
        $user->save();

        $this->assertTrue(Hash::check('new-test-password', $user->fresh()->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertArrayNotHasKey('avatar_path', $user->toArray());

        $user->email = 'updated@example.test';
        $this->assertNotNull($user->email_verified_at);
        $user->save();

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertTrue($user->wasChanged('email'));
        $this->assertTrue($user->wasChanged('email_verified_at'));
    }

    public function test_bulk_update_bypasses_model_event(): void
    {
        $user = User::factory()->create();

        // This deliberately demonstrates why production bulk writes need
        // explicit invariant handling; do not use this to update account emails.
        User::whereKey($user->id)->update(['email' => 'bulk@example.test']);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_application_identity_and_cv_path_are_not_mass_assignable(): void
    {
        $application = new JobApplication();
        $this->assertFalse($application->isFillable('user_id'));
        $this->assertFalse($application->isFillable('job_id'));
        $this->assertFalse($application->isFillable('cv_path'));
        $this->assertFalse($application->isFillable('resume_id'));
        $this->assertTrue($application->isFillable('expected_salary'));

        $application->cv_path = 'cvs/example.pdf';
        $application->expected_salary_amount = '1234.50';
        $application->expected_salary_currency = ' usd ';
        $application->expected_salary_period = SalaryPeriod::Annually;

        $this->assertArrayNotHasKey('cv_path', $application->toArray());
        $this->assertSame('1234.50', $application->expected_salary_amount);
        $this->assertSame('USD', $application->expected_salary_currency);
        $this->assertSame(SalaryPeriod::Annually, $application->expected_salary_period);
    }

    public function test_migrated_owner_can_restore_but_conflicting_mapping_cannot(): void
    {
        $job = $this->job();
        $owner = $job->employer->user;
        $otherOwner = User::factory()->create();
        Employer::factory()->for($otherOwner)->create();
        $application = JobApplication::factory()->for($job)->for(User::factory())->create();
        $job->delete();

        $this->assertNull(Job::find($job->id));
        $this->assertTrue(Job::withTrashed()->findOrFail($job->id)->trashed());
        $this->assertTrue(Job::onlyTrashed()->whereKey($job->id)->exists());
        $this->assertTrue($application->fresh()->job->trashed());

        $url = route('employer-job-post.restore', $job);
        $this->actingAs($otherOwner)->patch($url)->assertForbidden();
        $this->assertSoftDeleted($job);

        $this->actingAs($owner)->patch($url)->assertRedirect(route('employer-job-post.index', ['company_id' => $job->company_id]));
        $this->assertNotSoftDeleted($job);
        $this->assertDatabaseHas('job_applications', ['id' => $application->id, 'job_id' => $job->id]);

        $this->patch($url)->assertForbidden();

        $company = Company::create(['name' => 'Acme', 'slug' => 'acme']);
        $job->refresh();
        $job->company()->associate($company);
        $job->save();
        $job->delete();

        // Legacy ownership must not re-publish a company-linked job.
        $this->patch($url)->assertForbidden();
        $this->assertSoftDeleted($job);
    }

    private function job(): Job
    {
        return Job::factory()->for(Employer::factory()->for(User::factory()))->create();
    }
}