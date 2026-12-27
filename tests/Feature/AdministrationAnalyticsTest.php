<?php

namespace Tests\Feature;

use App\Actions\JobLifecycle;
use App\Actions\ModeratePlatform;
use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Jobs\GenerateRecruitmentReport;
use App\Models\AuditEntry;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\JobReport;
use App\Models\RecruitmentReport;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use App\Services\PublicJobCatalogue;
use App\Services\RecruitmentAnalytics;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class AdministrationAnalyticsTest extends TestCase
{
    use FreshDatabase;

    private function member(Company $company, string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, ['role' => $role, 'status' => 'active']);
        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_platform_admin' => true])->saveOrFail();
        return $user;
    }

    private function job(Company $company, array $attributes = []): Job
    {
        return Job::factory()->create($attributes + ['company_id' => $company->id, 'employer_id' => null]);
    }

    public function test_verified_platform_admin_only_and_company_verification_is_revision_guarded(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $owner = $this->member($company);
        $admin = $this->admin();
        $url = route('platform-admin.verify', $company);
        $this->actingAs($owner)->get(route('platform-admin.companies'))->assertForbidden();
        $this->patchJson($url, ['verified' => true, 'revision' => 1])->assertForbidden();
        $this->actingAs($admin)->get(route('platform-admin.companies'))->assertOk();
        $this->patch($url, ['verified' => true, 'revision' => 1])->assertRedirect();
        $this->assertNotNull($company->fresh()->verified_at);
        $this->patchJson($url, ['verified' => false, 'revision' => 1])->assertUnprocessable();
        $this->actingAs($owner)->patch(route('company-profile.update', $company), [
            'name' => 'Renamed Company', 'website' => 'https://example.org',
        ])->assertRedirect();
        $this->assertNull($company->fresh()->verified_at);
        $this->assertSame(3, $company->fresh()->verification_revision);
        $this->assertDatabaseHas('audit_entries', ['company_id' => $company->id, 'action' => 'company.verification_invalidated']);
        $this->actingAs($admin)->get(route('recruiter-activity.index', $company))->assertForbidden();
        $admin->forceFill(['email_verified_at' => null])->saveOrFail();
        $this->actingAs($admin)->patchJson($url, ['verified' => true, 'revision' => 3])->assertForbidden();
    }

    public function test_reports_and_hold_preserve_ats_and_prevent_public_access(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $owner = $this->member($company);
        $candidate = User::factory()->create();
        $admin = $this->admin();
        $job = $this->job($company);
        $application = JobApplication::factory()->create(['job_id' => $job->id, 'user_id' => $candidate->id]);
        $this->actingAs($candidate)->post(route('jobs.report', $job), ['reason' => 'fraud', 'details' => 'Confidential evidence'])->assertRedirect();
        $this->postJson(route('jobs.report', $job), ['reason' => 'fraud'])->assertUnprocessable();
        $report = JobReport::sole();
        $this->actingAs($owner)->patchJson(route('platform-admin.resolve', $report), [
            'status' => 'resolved', 'resolution' => 'Reviewed',
        ])->assertForbidden();
        $this->actingAs($admin)->patch(route('platform-admin.resolve', $report), [
            'status' => 'resolved', 'resolution' => 'Reviewed',
        ])->assertRedirect();
        $this->assertTrue(Job::publiclyVisible()->whereKey($job->id)->exists());
        $this->patchJson(route('platform-admin.resolve', $report), ['status' => 'dismissed', 'resolution' => 'Again'])->assertUnprocessable();
        $catalogue = app(PublicJobCatalogue::class);
        $this->assertTrue($catalogue->page([], 1)->getCollection()->contains('id', $job->id));
        $this->patch(route('platform-admin.hold', $job), ['blocked' => true, 'revision' => 1, 'reason' => 'Private moderation evidence'])->assertRedirect();
        $this->assertFalse(Job::publiclyVisible()->whereKey($job->id)->exists());
        $this->assertFalse($catalogue->page([], 1)->getCollection()->contains('id', $job->id));
        $this->get(route('jobs.show', $job))->assertNotFound();
        $this->assertSame(JobStatus::Published, $job->fresh()->status);
        $this->assertSame(ApplicationStatus::Applied, $application->fresh()->status);
        $this->assertSame(1, $application->statusHistory()->count());
        $this->actingAs($owner)->get(route('recruiter-activity.index', $company))->assertOk()
            ->assertDontSee('Private moderation evidence')->assertDontSee('Confidential evidence');
        $this->assertFalse($owner->can('duplicate', $job->fresh()));
        $this->actingAs($admin)->patchJson(route('platform-admin.hold', $job), ['blocked' => false, 'revision' => 1, 'reason' => 'Stale'])->assertUnprocessable();
        $this->patch(route('platform-admin.hold', $job), ['blocked' => false, 'revision' => 2, 'reason' => 'Cleared'])->assertRedirect();
        $this->assertTrue(Job::publiclyVisible()->whereKey($job->id)->exists());
        $this->assertDatabaseHas('audit_entries', ['action' => 'job.moderation_held', 'visibility' => 'platform']);
    }

    public function test_moderation_and_audit_rollback_together(): void
    {
        $company = Company::factory()->create();
        $job = $this->job($company);
        $admin = $this->admin();
        AuditEntry::creating(fn () => throw new \RuntimeException('Audit storage unavailable'));
        try {
            app(ModeratePlatform::class)->hold($admin, $job, true, 1, 'Review');
            $this->fail('An audit failure must abort moderation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit storage unavailable', $exception->getMessage());
        }
        $this->assertNull($job->fresh()->moderation_blocked_at);
        $this->assertSame(1, $job->fresh()->moderation_revision);
        $this->assertDatabaseMissing('audit_entries', ['action' => 'job.moderation_held']);
    }

    public function test_held_scheduled_job_never_publishes_until_released(): void
    {
        $company = Company::factory()->create();
        $owner = $this->member($company);
        $admin = $this->admin();
        $job = $this->job($company, ['status' => JobStatus::Draft, 'published_at' => null]);
        $lifecycle = app(JobLifecycle::class);
        $lifecycle->publish($owner, $job, now()->addDays(2), now()->addHour());
        app(ModeratePlatform::class)->hold($admin, $job, true, 1, 'Review');
        $this->travel(2)->hours();
        $this->assertFalse($lifecycle->publishDue($job->id));
        $this->assertSame(JobStatus::Scheduled, $job->fresh()->status);
        app(ModeratePlatform::class)->hold($admin, $job, false, 2, 'Cleared');
        $this->assertFalse(Job::publiclyVisible()->whereKey($job->id)->exists());
        $this->assertTrue($lifecycle->publishDue($job->id));
        $this->assertTrue(Job::publiclyVisible()->whereKey($job->id)->exists());
        $this->assertDatabaseHas('audit_entries', ['action' => 'job.status_changed', 'subject_id' => (string) $job->id, 'actor_id' => $owner->id]);
        $this->travelBack();
    }

    public function test_cohort_counts_distinct_historical_stages_and_csv_reuses_requester_authorization(): void
    {
        $this->withoutVite();
        Queue::fake();
        Storage::fake('private');
        $company = Company::factory()->create();
        $owner = $this->member($company);
        $peer = $this->member($company, 'recruiter');
        $outsider = $this->member(Company::factory()->create());
        $job = $this->job($company);
        $application = JobApplication::factory()->create(['job_id' => $job->id, 'created_at' => now()->subDays(2)]);
        foreach ([ApplicationStatus::UnderReview, ApplicationStatus::UnderReview, ApplicationStatus::Hired] as $status) {
            $history = $application->statusHistory()->make(['to_status' => $status, 'source' => 'fixture', 'occurred_at' => now()]);
            $history->actor_id = $owner->id;
            $history->saveOrFail();
        }
        JobApplication::factory()->create(['job_id' => $job->id, 'created_at' => now()->subDay()]);
        JobApplication::factory()->create(['job_id' => $job->id, 'created_at' => now()->subDays(10)]);
        JobApplication::factory()->create(['job_id' => $this->job(Company::factory()->create())->id]);
        $job->delete();
        $cohort = app(RecruitmentAnalytics::class)->cohort($owner, $company, 7);
        $this->assertSame(2, $cohort['submitted']);
        $this->assertSame(1, $cohort['reached']['under_review']);
        $this->assertSame(1, $cohort['reached']['hired']);
        $this->assertEquals(50, $cohort['hire_rate']);
        $this->actingAs($outsider)->get(route('recruiter-dashboard.show', $company))->assertForbidden();
        $this->get(route('recruiter-activity.index', $company))->assertForbidden();
        $this->actingAs($owner)->get(route('recruiter-dashboard.show', [$company, 'days' => 7]))->assertOk()
            ->assertViewHas('cohort', fn ($data) => $data['submitted'] === 2);
        $this->getJson(route('recruiter-dashboard.show', [$company, 'days' => 365]))->assertUnprocessable();
        $response = $this->postJson(route('recruitment-reports.store', $company), ['days' => 7])->assertAccepted();
        $report = RecruitmentReport::findOrFail($response->json('id'));
        Queue::assertPushed(GenerateRecruitmentReport::class);
        (new GenerateRecruitmentReport($report->id))->handle(app(CompanyRecruitmentQueries::class));
        $report->refresh();
        $this->assertSame('completed', $report->status);
        $this->assertStringContainsString("cohort_reached_hired,1\n", Storage::disk('private')->get($report->path));
        $this->get(route('recruitment-reports.download', $report))->assertOk();
        $this->actingAs($peer)->get(route('recruitment-reports.download', $report))->assertForbidden();
        $company->users()->updateExistingPivot($owner->id, ['status' => 'suspended']);
        $this->actingAs($owner)->get(route('recruitment-reports.download', $report))->assertForbidden();
    }
}
