<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Events\ApplicationStatusChanged;
use App\Jobs\SendInterviewReminder;
use App\Models\Company;
use App\Models\Interview;
use App\Models\InterviewHistory;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\InterviewReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class InterviewManagementTest extends TestCase
{
    use FreshDatabase;

    private function member(Company $company, string $role = 'recruiter', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function application(Company $company, ?User $candidate = null): JobApplication
    {
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);

        return JobApplication::factory()->for($job)->for($candidate ?? User::factory()->create(), 'user')
            ->create(['status' => ApplicationStatus::Shortlisted]);
    }

    private function clock(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'UTC'));
    }

    private function slot(array $extra = []): array
    {
        return array_replace([
            'starts_at' => '2027-01-02T16:00+05:30', 'timezone' => 'Asia/Kolkata',
            'duration' => 30, 'location' => 'Room A',
        ], $extra);
    }

    private function book(JobApplication $application, array $extra = []): Interview
    {
        $this->postJson(route('interviews.store', $application), $this->slot($extra))->assertRedirect(route('interviews.show', $application));

        return $application->interviews()->latest('id')->firstOrFail();
    }

    private function remind(Interview $interview, ?int $revision = null): void
    {
        app()->call([new SendInterviewReminder($interview->id, $revision ?? $interview->revision), 'handle']);
    }

    public function test_schedule_checks_availability_and_moves_ats_atomically_with_utc_and_history(): void
    {
        $this->clock();
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $application = $this->application($company);
        Event::fake([ApplicationStatusChanged::class]);
        $this->actingAs($recruiter)->postJson(route('interviews.store', $application), $this->slot(['check_only' => true]))
            ->assertOk()->assertJson(['available' => true]);
        $this->assertDatabaseCount('interviews', 0);
        $this->assertSame(ApplicationStatus::Shortlisted, $application->fresh()->status);
        $interview = $this->book($application);
        $this->assertEquals($recruiter->id, $interview->interviewer_id);
        $this->assertEquals($application->user_id, $interview->candidate_id);
        $this->assertSame('2027-01-02 10:30:00', $interview->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-02 11:00:00', $interview->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-01 10:30:00', $interview->reminder_due_at->format('Y-m-d H:i:s'));
        $this->assertSame(ApplicationStatus::InterviewScheduled, $application->fresh()->status);
        $this->assertDatabaseHas('interview_histories', ['interview_id' => $interview->id, 'revision' => 1, 'action' => 'scheduled']);
        $this->assertDatabaseHas('application_status_histories', ['job_application_id' => $application->id, 'from_status' => 'shortlisted', 'to_status' => 'interview_scheduled']);
        Event::assertDispatched(ApplicationStatusChanged::class);
        $this->postJson(route('interviews.store', $application), $this->slot())->assertUnprocessable();

        $this->actingAs($application->user)
            ->get(route('interviews.show', $application))
            ->assertOk()
            ->assertSee('2 Jan 2027, 16:00 +05:30 (Asia/Kolkata)')
            ->assertSee('2 Jan 2027, 16:30 +05:30 (Asia/Kolkata)')
            ->assertSee('Room A')
            ->assertDontSee('Reschedule interview');

        $this->get(route('interviews.index'))
            ->assertOk()
            ->assertSee('2 Jan 2027, 16:00 +05:30 (Asia/Kolkata)');
    }

    public function test_utc_offsets_dst_nonexistent_times_and_past_times_are_validated(): void
    {
        $this->clock();
        $company = Company::factory()->create();
        $application = $this->application($company);
        $this->actingAs($this->member($company));
        foreach ([
            ['starts_at' => '2027-01-02T16:00+00:00'], // incorrect timezone offset
            ['starts_at' => '2027-03-14T02:30-05:00', 'timezone' => 'America/New_York'], // DST gap
            ['starts_at' => '2027-02-30T16:00+05:30'], // invalid calendar date
            ['starts_at' => '2027-01-01T10:00+05:30'], // past
            ['timezone' => 'Not/AZone'],
            ['duration' => 181],
        ] as $invalid) {
            $this->postJson(route('interviews.store', $application), $this->slot($invalid))->assertUnprocessable();
        }
        // DST fold is explicit: the second 01:30 has offset -05:00.
        $interview = $this->book($application, ['starts_at' => '2027-11-07T01:30-05:00', 'timezone' => 'America/New_York']);
        $this->assertSame('2027-11-07 06:30:00', $interview->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_candidate_and_interviewer_conflicts_across_companies_and_roles_are_private(): void
    {
        $this->clock();
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $recruiter = $this->member($a);
        $other = $this->member($b);
        $b->users()->attach($recruiter->id, ['role' => 'recruiter', 'status' => 'active']);
        $first = $this->application($a);
        $sharedCandidate = $this->application($b, $first->user);
        $sharedRecruiter = $this->application($b);
        $crossRole = $this->application($b, $recruiter);
        $this->actingAs($recruiter);
        $this->book($first, ['location' => 'Secret other tenant location']);
        $this->postJson(route('interviews.store', $sharedRecruiter), $this->slot())->assertUnprocessable();
        $this->actingAs($other)->postJson(route('interviews.store', $sharedCandidate), $this->slot(['check_only' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('interview')->assertDontSee('Secret other tenant location');
        $this->postJson(route('interviews.store', $crossRole), $this->slot())->assertUnprocessable();
        $this->book($sharedCandidate, ['starts_at' => '2027-01-02T16:30+05:30']); // touching boundary is OK
        $this->assertDatabaseCount('interviews', 2);
    }

    public function test_reschedule_revision_cancellation_and_new_round_are_consistent(): void
    {
        $this->clock();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $application = $this->application($company);
        $this->actingAs($recruiter);
        $interview = $this->book($application);
        $update = route('interviews.update', [$application, $interview->id]);
        $cancel = route('interviews.cancel', [$application, $interview->id]);
        $this->patchJson($update, $this->slot(['revision' => 1, 'check_only' => true]))->assertOk();
        $this->patchJson($update, $this->slot(['revision' => 1, 'starts_at' => '2027-01-03T16:00+05:30']))->assertRedirect();
        $this->assertSame(2, $interview->fresh()->revision);
        $this->assertSame('2027-01-02 10:30:00', $interview->fresh()->reminder_due_at->format('Y-m-d H:i:s'));
        $this->patchJson($cancel, ['revision' => 1, 'reason' => 'Stale'])->assertUnprocessable();
        $this->patchJson($cancel, ['revision' => 2, 'reason' => 'Panel unavailable'])->assertRedirect();
        $this->assertSame(InterviewStatus::Cancelled, $interview->fresh()->status);
        $this->assertSame(ApplicationStatus::Shortlisted, $application->fresh()->status);
        $this->assertSame(['scheduled', 'rescheduled', 'cancelled'], $interview->histories()->orderBy('revision')->pluck('action')->all());
        $this->book($application);
        $this->assertSame(2, $application->interviews()->count());
    }

    public function test_feedback_is_private_and_required_before_offer(): void
    {
        $this->clock();
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $colleague = $this->member($company);
        $application = $this->application($company);
        $this->actingAs($recruiter);
        $interview = $this->book($application);
        $complete = route('interviews.complete', [$application, $interview->id]);
        $offer = route('job-applications.status.update', $application);
        $feedback = ['revision' => 1, 'rating' => 5, 'feedback' => 'Private evaluation evidence'];
        $this->patchJson($complete, $feedback)->assertUnprocessable();
        $this->patchJson($offer, ['expected_status' => 'interview_scheduled', 'status' => 'offer_extended'])->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 11:01:00', 'UTC'));
        $this->actingAs($colleague)->patchJson($complete, $feedback)->assertForbidden();
        $this->actingAs($recruiter)->patchJson($complete, $feedback)->assertRedirect();
        $this->patchJson($complete, $feedback)->assertUnprocessable();
        $this->assertSame(InterviewStatus::Completed, $interview->fresh()->status);
        $this->get(route('interviews.show', $application))->assertOk()->assertSee('Private evaluation evidence');
        $this->patchJson($offer, ['expected_status' => 'interview_scheduled', 'status' => 'offer_extended'])->assertRedirect();
        $this->actingAs($application->user)->get(route('interviews.show', $application))->assertOk()
            ->assertDontSee('Private evaluation evidence')->assertDontSee('Internal feedback');
    }

    public function test_foreign_membership_candidate_and_mismatched_interview_cannot_mutate(): void
    {
        $this->clock();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $application = $this->application($company);
        $otherApplication = $this->application($company);
        $this->actingAs($recruiter);
        $interview = $this->book($application);
        $this->patchJson(route('interviews.cancel', [$otherApplication, $interview->id]), ['revision' => 1, 'reason' => 'No'])->assertNotFound();
        $foreign = $this->member(Company::factory()->create(), 'owner');
        $suspended = $this->member($company, 'recruiter', 'suspended');
        $viewer = $this->member($company, 'viewer');
        foreach ([$foreign, $suspended, $viewer, $application->user] as $denied) {
            $this->actingAs($denied)->postJson(route('interviews.store', $application), $this->slot())->assertForbidden();
            $this->patchJson(route('interviews.cancel', [$application, $interview->id]), ['revision' => 1, 'reason' => 'No'])->assertForbidden();
            if ($denied->id !== $application->user_id) {
                $this->get(route('interviews.show', $application))->assertForbidden();
            }
        }
        $this->assertSame(InterviewStatus::Scheduled, $interview->fresh()->status);
    }

    public function test_withdrawal_rejection_and_archive_prevent_or_cancel_active_interviews(): void
    {
        $this->clock();
        $company = Company::factory()->create();
        $recruiter = $this->member($company, 'owner');
        $application = $this->application($company);
        $this->actingAs($recruiter);
        $interview = $this->book($application);
        $this->deleteJson(route('employer-job-post.destroy', $application->job_id))->assertUnprocessable();
        $this->actingAs($application->user)->patch(route('my-job-applications.withdraw', $application))->assertRedirect();
        $this->assertSame(InterviewStatus::Cancelled, $interview->fresh()->status);
        $this->assertSame(ApplicationStatus::Withdrawn, $application->fresh()->status);
        $this->actingAs($recruiter)->delete(route('employer-job-post.destroy', $application->job_id))->assertRedirect();

        $other = $this->application($company);
        $replacement = $this->book($other);
        $this->patchJson(route('employer-job-post.applications.bulk-status', $other->job_id), [
            'applications' => [$other->id => 'interview_scheduled'], 'status' => 'rejected', 'confirmed' => true,
        ])->assertRedirect();
        $this->assertSame(InterviewStatus::Cancelled, $replacement->fresh()->status);
        $this->assertSame(ApplicationStatus::Rejected, $other->fresh()->status);
    }

    public function test_reminder_dispatch_due_window_retry_and_stale_revision_are_safe(): void
    {
        $this->clock();
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $application = $this->application($company);
        $this->actingAs($recruiter);
        $interview = $this->book($application);
        Queue::fake([SendInterviewReminder::class]);
        $this->artisan('interviews:dispatch-reminders')->assertSuccessful();
        Queue::assertNotPushed(SendInterviewReminder::class);
        $this->travel(2)->hours();
        $this->artisan('interviews:dispatch-reminders')->assertSuccessful();
        Queue::assertPushed(SendInterviewReminder::class, fn ($job) =>
            $job->interviewId === $interview->id && $job->revision === 1 && $job->queue === 'notifications');
        $this->patchJson(route('interviews.update', [$application, $interview->id]), $this->slot([
            'revision' => 1, 'starts_at' => '2027-01-02T17:00+05:30',
        ]))->assertRedirect();
        $this->remind($interview, 1);
        $this->assertDatabaseCount('notifications', 0);
        $interview->refresh();
        $this->travel(1)->hours();
        $this->remind($interview);
        $this->remind($interview);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertNotNull($interview->fresh()->reminded_at);
        $this->assertDatabaseHas('notifications', ['id' => InterviewReminder::key($interview->id, 2, $application->user_id)]);
        $this->actingAs($application->user)->get(route('interviews.index'))->assertOk()->assertSee('Reminder: upcoming interview');
    }

    public function test_reminder_rechecks_revocation_cancellation_and_expired_appointments(): void
    {
        $this->clock();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $admin = $this->member($company, 'admin');
        $application = $this->application($company);
        $this->actingAs($recruiter);
        $interview = $this->book($application);
        $company->memberships()->where('user_id', $recruiter->id)->update(['status' => 'suspended']);
        $this->travel(2)->hours();
        $this->remind($interview);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['id' => InterviewReminder::key($interview->id, 1, $application->user_id)]);
        $this->actingAs($admin)->patchJson(route('interviews.cancel', [$application, $interview->id]), ['revision' => 1, 'reason' => 'Organizer unavailable'])->assertRedirect();
        $this->remind($interview, 1);
        $this->remind($interview->fresh());
        $this->assertDatabaseCount('notifications', 1);
        $next = $this->book($application);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:31:00', 'UTC'));
        $this->remind($next);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_history_write_failure_rolls_back_booking_and_ats_events(): void
    {
        $this->clock();
        $company = Company::factory()->create();
        $application = $this->application($company);
        $this->actingAs($this->member($company));
        Event::fake([ApplicationStatusChanged::class]);
        InterviewHistory::creating(fn () => throw new RuntimeException('Simulated history failure'));
        $this->postJson(route('interviews.store', $application), $this->slot())->assertServerError();
        $this->assertDatabaseCount('interviews', 0);
        $this->assertSame(ApplicationStatus::Shortlisted, $application->fresh()->status);
        Event::assertNotDispatched(ApplicationStatusChanged::class);
    }
}
