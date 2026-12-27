<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationStatusChanged;
use App\Models\ApplicationStatusHistory;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class CompleteAtsTest extends TestCase
{
    use FreshDatabase;

    private function member(Company $company, string $role = 'recruiter', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function job(Company $company): Job
    {
        return Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);
    }

    private function transition(JobApplication $application, string $from, string $to)
    {
        return $this->patchJson(route('job-applications.status.update', $application), [
            'expected_status' => $from, 'status' => $to,
        ]);
    }

    private function scorecard(array $extra = []): array
    {
        return array_replace([
            'technical_score' => 4, 'experience_score' => 3, 'communication_score' => 5,
            'recommendation' => 'advance', 'summary' => 'Evidence from interview preparation', 'revision' => 0,
        ], $extra);
    }

    private function bulk(Job $job, array $applications, string $target = 'under_review', array $extra = [])
    {
        return $this->patchJson(route('employer-job-post.applications.bulk-status', $job), array_replace([
            'applications' => $applications, 'status' => $target, 'confirmed' => true,
        ], $extra));
    }

    public function test_full_pipeline_is_validated_audited_and_visible_to_the_candidate(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $job = $this->job($company);
        $application = JobApplication::factory()->for($job)->create();
        $events = [];
        Event::listen(ApplicationStatusChanged::class, function ($event) use (&$events) {
            $this->assertSame(0, DB::transactionLevel());
            $events[] = $event;
        });

        $this->actingAs($recruiter);
        $this->transition($application, 'applied', 'hired')->assertUnprocessable();
        $this->transition($application, 'applied', 'under_review')->assertRedirect();
        $this->transition($application, 'applied', 'rejected')->assertUnprocessable();
        $this->transition($application, 'under_review', 'shortlisted')->assertRedirect();
        $this->transition($application, 'shortlisted', 'offer_extended')->assertUnprocessable();
        $this->get(route('employer-job-post.applications', $job))->assertOk()->assertSee('Schedule or manage interviews');
        $this->transition($application, 'shortlisted', 'interview_scheduled')->assertUnprocessable();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-01 09:00:00', 'UTC'));
        $this->post(route('interviews.store', $application), [
            'starts_at' => '2027-01-01T10:00+00:00', 'timezone' => 'UTC',
            'duration' => 30, 'location' => 'Meeting room',
        ])->assertRedirect();
        $interview = $application->interviews()->sole();
        $this->transition($application, 'interview_scheduled', 'offer_extended')->assertUnprocessable();
        $this->travel(2)->hours();
        $this->patch(route('interviews.complete', [$application, $interview->id]), [
            'revision' => 1, 'rating' => 4, 'feedback' => 'Strong role-specific evidence.',
        ])->assertRedirect();
        $this->transition($application, 'interview_scheduled', 'offer_extended')->assertRedirect();
        $this->transition($application, 'offer_extended', 'hired')->assertRedirect();
        $this->transition($application, 'hired', 'rejected')->assertUnprocessable();
        $this->assertSame(ApplicationStatus::Hired, $application->fresh()->status);
        $this->assertSame(6, $application->statusHistory()->count());
        $this->assertCount(5, $events);
        $this->assertSame('hired', end($events)->toStatus);
        $this->assertDatabaseHas('application_status_histories', [
            'job_application_id' => $application->id, 'from_status' => 'offer_extended', 'to_status' => 'hired',
            'actor_id' => $recruiter->id, 'source' => 'recruiter',
        ]);
        $counts = app(CompanyRecruitmentQueries::class)->companyCounts($recruiter, $company);
        $this->assertSame(1, $counts['statuses']['hired']);
        $this->assertSame(0, $counts['statuses']['interview_scheduled']);

        $this->actingAs($application->user)->get(route('my-job-applications.history', $application))
            ->assertOk()->assertSee('Interview scheduled')->assertSee('Offer extended')->assertSee('Hired')
            ->assertDontSee($recruiter->name);
        $this->patchJson(route('my-job-applications.withdraw', $application))->assertUnprocessable();
        $this->assertSame(6, $application->statusHistory()->count());
    }

    public function test_candidate_can_withdraw_after_interview_or_offer_but_recruiter_cannot_withdraw(): void
    {
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $job = $this->job($company);
        foreach ([ApplicationStatus::InterviewScheduled, ApplicationStatus::OfferExtended] as $status) {
            $application = JobApplication::factory()->for($job)->create(['status' => $status]);
            $this->actingAs($recruiter);
            $this->transition($application, $status->value, 'withdrawn')->assertUnprocessable();
            $this->actingAs($application->user)->patch(route('my-job-applications.withdraw', $application))->assertRedirect();
            $this->patch(route('my-job-applications.withdraw', $application))->assertRedirect();
            $this->assertSame(ApplicationStatus::Withdrawn, $application->fresh()->status);
            $this->assertSame(2, $application->statusHistory()->count());
            $this->actingAs($recruiter)->postJson(route('job-applications.notes.store', $application), ['body' => 'Late note'])->assertForbidden();
        }
    }

    public function test_private_append_only_notes_and_independent_revision_checked_scorecards(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $first = $this->member($company);
        $second = $this->member($company, 'admin');
        $job = $this->job($company);
        $application = JobApplication::factory()->for($job)->create();
        $notes = route('job-applications.notes.store', $application);
        $evaluation = route('job-applications.evaluation.save', $application);
        $review = route('job-applications.review', $application);
        $this->actingAs($first)->post($notes, [
            'body' => 'Internal recruiter note <script>alert(1)</script>', 'author_id' => $second->id,
        ])->assertRedirect($review);
        $this->post($notes, ['body' => 'Additional correction'])->assertRedirect();
        $this->assertSame(2, $application->recruiterNotes()->count());
        $this->assertEquals($first->id, $application->recruiterNotes()->oldest('id')->first()->author_id);
        $this->postJson($notes, ['body' => str_repeat('x', 2001)])->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->putJson($evaluation, $this->scorecard(['technical_score' => 6]))->assertUnprocessable()->assertJsonValidationErrors('technical_score');
        $this->put($evaluation, $this->scorecard(['reviewer_id' => $second->id]))->assertRedirect($review);
        $firstEvaluation = $application->evaluations()->sole();
        $this->assertEquals($first->id, $firstEvaluation->reviewer_id);
        $this->assertSame(1, $firstEvaluation->revision);
        $this->putJson($evaluation, $this->scorecard(['technical_score' => 1]))->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->put($evaluation, $this->scorecard(['technical_score' => 5, 'revision' => 1]))->assertRedirect();
        $this->assertSame(2, $firstEvaluation->fresh()->revision);
        $this->assertSame(5, $firstEvaluation->fresh()->technical_score);

        $this->actingAs($second)->put($evaluation, $this->scorecard(['reviewer_id' => $first->id, 'recommendation' => 'hold']))->assertRedirect();
        $this->assertSame(2, $application->evaluations()->count());
        $this->assertSame('advance', $firstEvaluation->fresh()->recommendation->value);
        $this->assertSame(ApplicationStatus::Applied, $application->fresh()->status);
        $this->assertSame(1, $application->statusHistory()->count());
        $this->get($review)->assertOk()->assertSee('Internal recruiter note')->assertSee('Additional correction')
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('Evidence from interview preparation');

        $this->actingAs($application->user)->get($review)->assertForbidden();
        $this->postJson($notes, ['body' => 'Candidate note'])->assertForbidden();
        $this->putJson($evaluation, $this->scorecard())->assertForbidden();
        $this->get(route('my-job-applications.history', $application))->assertOk()
            ->assertDontSee('Internal recruiter note')->assertDontSee('Evidence from interview preparation');
    }

    public function test_foreign_viewer_suspended_unverified_and_self_review_are_denied(): void
    {
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $self = $this->member($company);
        $job = $this->job($company);
        $application = JobApplication::factory()->for($job)->for($self, 'user')->create();
        $this->actingAs($owner)->post(route('job-applications.notes.store', $application), ['body' => 'Private panel note'])->assertRedirect();
        $foreign = $this->member(Company::factory()->create(), 'owner');
        $suspended = $this->member($company, 'admin', 'suspended');
        $viewer = $this->member($company, 'viewer');
        foreach ([$foreign, $viewer, $suspended, $self] as $denied) {
            $this->actingAs($denied)->get(route('job-applications.review', $application))->assertForbidden();
            $this->postJson(route('job-applications.notes.store', $application), ['body' => 'Denied'])->assertForbidden();
            $this->putJson(route('job-applications.evaluation.save', $application), $this->scorecard())->assertForbidden();
            $this->transition($application, 'applied', 'under_review')->assertForbidden();
        }
        $unverified = User::factory()->unverified()->create();
        $company->users()->attach($unverified->id, ['role' => 'admin', 'status' => 'active']);
        $this->actingAs($unverified)->get(route('job-applications.review', $application))->assertRedirect(route('verification.notice'));
        $this->assertSame(1, $application->recruiterNotes()->count());
        $this->assertSame(0, $application->evaluations()->count());
    }

    public function test_archived_and_terminal_applications_are_read_only_for_reviews(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $job = $this->job($company);
        $application = JobApplication::factory()->for($job)->create();
        $this->actingAs($recruiter)->post(route('job-applications.notes.store', $application), ['body' => 'Retained note'])->assertRedirect();
        $this->put(route('job-applications.evaluation.save', $application), $this->scorecard())->assertRedirect();
        $this->transition($application, 'applied', 'rejected')->assertRedirect();
        $this->assertSame(
            ApplicationStatus::Rejected,
            $application->fresh()->status
        );

        $response = $this->get(
            route('job-applications.review', $application)
        );

        $response->assertOk();
        $response->assertSee('Retained note');
        $response->assertDontSee('Add note');
        $this->postJson(route('job-applications.notes.store', $application), ['body' => 'Denied'])->assertForbidden();
        $this->putJson(route('job-applications.evaluation.save', $application), $this->scorecard(['revision' => 1]))->assertForbidden();

        $other = JobApplication::factory()->for($job)->create();
        $job->delete();
        $this->get(route('job-applications.review', $other))->assertOk()->assertSee('Archived job');
        $this->postJson(route('job-applications.notes.store', $other), ['body' => 'Denied'])->assertForbidden();
        $this->putJson(route('job-applications.evaluation.save', $other), $this->scorecard())->assertForbidden();
        $this->bulk($job, [$other->id => 'applied'])->assertNotFound();
    }

    public function test_bulk_triage_uses_same_history_and_post_commit_events(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $job = $this->job($company);
        $first = JobApplication::factory()->for($job)->create();
        $second = JobApplication::factory()->for($job)->create();
        $events = [];
        Event::listen(ApplicationStatusChanged::class, function ($event) use (&$events) {
            $this->assertSame(0, DB::transactionLevel());
            $events[] = $event->applicationId;
        });
        $this->actingAs($recruiter)->get(route('employer-job-post.applications', $job))->assertOk()->assertSee('Bulk status update');
        $selection = [$first->id => 'applied', $second->id => 'applied'];
        $this->bulk($job, $selection, 'hired')->assertUnprocessable();
        $this->bulk($job, $selection, 'under_review', ['confirmed' => false])->assertUnprocessable();
        $this->bulk($job, $selection)->assertRedirect(route('employer-job-post.applications', $job));

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $events);
        foreach ([$first, $second] as $application) {
            $this->assertSame(ApplicationStatus::UnderReview, $application->fresh()->status);
            $this->assertSame(2, $application->statusHistory()->count());
            $this->assertDatabaseHas('application_status_histories', [
                'job_application_id' => $application->id, 'actor_id' => $recruiter->id,
                'from_status' => 'applied', 'to_status' => 'under_review',
            ]);
        }
        $this->bulk($job, $selection)->assertUnprocessable();
        $this->assertCount(2, $events);
    }

    public function test_bulk_preflight_rejects_stale_mixed_foreign_and_self_selections(): void
    {
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $job = $this->job($company);
        $first = JobApplication::factory()->for($job)->create();
        $reviewed = JobApplication::factory()->for($job)->create(['status' => ApplicationStatus::UnderReview]);
        $sameCompany = JobApplication::factory()->for($this->job($company))->create();
        $foreign = JobApplication::factory()->for($this->job(Company::factory()->create()))->create();
        $self = JobApplication::factory()->for($job)->for($recruiter, 'user')->create();

        Event::fake([ApplicationStatusChanged::class]);
        $this->actingAs($recruiter);
        $this->bulk($job, [$first->id => 'applied', $reviewed->id => 'applied'])->assertUnprocessable();
        $this->bulk($job, [$first->id => 'applied', $reviewed->id => 'under_review'])->assertUnprocessable();
        $this->bulk($job, [$first->id => 'applied', $sameCompany->id => 'applied'])->assertUnprocessable();
        $this->bulk($job, [$first->id => 'applied', $foreign->id => 'applied'])->assertUnprocessable();
        $this->bulk($job, [$first->id => 'applied', $self->id => 'applied'])->assertForbidden();
        $this->bulk($job, ['not-an-id' => 'applied'])->assertUnprocessable();
        $this->bulk($job, array_fill_keys(range(1, 51), 'applied'))->assertUnprocessable();
        $this->assertSame(ApplicationStatus::Applied, $first->fresh()->status);
        $this->assertSame(1, $first->statusHistory()->count());
        Event::assertNotDispatched(ApplicationStatusChanged::class);

        $outsider = $this->member(Company::factory()->create(), 'owner');
        $this->actingAs($outsider)->bulk($job, [$first->id => 'applied'])->assertForbidden();
    }

    public function test_bulk_rolls_back_all_statuses_histories_and_events_on_write_failure(): void
    {
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $job = $this->job($company);
        $first = JobApplication::factory()->for($job)->create();
        $second = JobApplication::factory()->for($job)->create();
        Event::fake([ApplicationStatusChanged::class]);
        ApplicationStatusHistory::creating(function (ApplicationStatusHistory $history) use ($second) {
            if ((int) $history->job_application_id === (int) $second->id) {
                throw new RuntimeException('Simulated second history failure');
            }
        });

        $this->actingAs($recruiter)->bulk($job, [$first->id => 'applied', $second->id => 'applied'])->assertServerError();
        foreach ([$first, $second] as $application) {
            $this->assertSame(ApplicationStatus::Applied, $application->fresh()->status);
            $this->assertSame(1, $application->statusHistory()->count());
        }
        Event::assertNotDispatched(ApplicationStatusChanged::class);
    }
}
