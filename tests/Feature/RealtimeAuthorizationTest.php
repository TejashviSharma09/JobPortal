<?php

namespace Tests\Feature;

use App\Events\ApplicationStatusChanged;
use App\Events\CommittedEvents;
use App\Events\JobPublished;
use App\Events\RealtimeRefresh;
use App\Listeners\BroadcastRecruitmentRefresh;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class RealtimeAuthorizationTest extends TestCase
{
    use FreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Pusher-compatible signing uses local credentials; no running socket server needed.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
    }

    private function authorizeChannel(string $name)
    {
        return $this->postJson(route('realtime.auth'), ['socket_id' => '123.456', 'channel_name' => $name]);
    }

    private function member(Company $company, string $role = 'recruiter', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    public function test_private_candidate_channel_is_self_only_and_verified(): void
    {
        $candidate = User::factory()->create();
        $other = User::factory()->create();
        $channel = "private-users.{$candidate->id}.applications";
        $this->authorizeChannel($channel)->assertUnauthorized();
        $this->actingAs($other)->authorizeChannel($channel)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create())->authorizeChannel($channel)->assertForbidden();
        $this->actingAs($candidate)->authorizeChannel($channel)->assertOk()->assertJsonStructure(['auth']);
        $this->authorizeChannel("private-users.{$other->id}.applications")->assertForbidden();
        $this->authorizeChannel('catalogue')->assertForbidden(); // public subscriptions do not use auth
        $this->authorizeChannel('private-unknown')->assertForbidden();
    }

    public function test_private_and_presence_channels_recheck_current_membership_for_every_subscription(): void
    {
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $channels = ["private-companies.{$company->id}.recruitment", "presence-companies.{$company->id}.presence"];
        foreach ([$this->member($company, 'viewer'), $this->member($company, 'recruiter', 'suspended'), $this->member(Company::factory()->create(), 'owner')] as $denied) {
            foreach ($channels as $channel) {
                $this->actingAs($denied)->authorizeChannel($channel)->assertForbidden();
            }
        }
        $this->actingAs($recruiter)->authorizeChannel($channels[0])->assertOk()->assertJsonStructure(['auth']);
        $presence = $this->authorizeChannel($channels[1])->assertOk()->assertJsonStructure(['auth', 'channel_data']);
        $this->assertStringNotContainsString($recruiter->email, $presence->getContent());
        $company->memberships()->where('user_id', $recruiter->id)->update(['status' => 'suspended']);
        foreach ($channels as $channel) {
            $this->authorizeChannel($channel)->assertForbidden();
        }
    }

    public function test_post_commit_refreshes_have_only_safe_payload_and_expected_channel_names(): void
    {
        $company = Company::factory()->create();
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);
        $application = JobApplication::factory()->for($job)->create();
        $history = $application->statusHistory()->sole();
        Event::fake([RealtimeRefresh::class]);
        $domain = new ApplicationStatusChanged($application->id, $job->id, $company->id, $history->id, 'applied', 'under_review');

        DB::beginTransaction();
        CommittedEvents::dispatch($domain);
        DB::rollBack();
        Event::assertNotDispatched(RealtimeRefresh::class);
        DB::transaction(fn () => CommittedEvents::dispatch($domain));
        Event::assertDispatched(RealtimeRefresh::class, fn ($event) =>
            $event->broadcastOn()[0]->name === "private-users.{$application->user_id}.applications"
            && $event->broadcastWith() === ['refresh' => true]);
        Event::assertDispatched(RealtimeRefresh::class, fn ($event) =>
            $event->broadcastOn()[0]->name === "private-companies.{$company->id}.recruitment"
            && $event->broadcastWith() === ['refresh' => true]);

        app(BroadcastRecruitmentRefresh::class)->handle(new JobPublished($job->id, $company->id));
        Event::assertDispatched(RealtimeRefresh::class, fn ($event) =>
            $event->broadcastOn()[0]->name === 'catalogue' && $event->broadcastWith() === ['refresh' => true]);
    }
}
