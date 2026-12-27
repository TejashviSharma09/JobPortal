<?php

namespace Tests\Feature\Integrations;

use App\Enums\ApplicationStatus;
use App\Events\JobPublished;
use App\Jobs\DeliverPartnerWebhook;
use App\Jobs\SyncPublicJobIndex;
use App\Models\Company;
use App\Models\GoogleCalendarConnection;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\Integrations\GoogleCalendarClient;
use App\Services\Integrations\InterviewCalendarSync;
use App\Services\Integrations\PartnerWebhook;
use App\Services\InterviewRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Mockery;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class SearchWebhookCalendarTest extends TestCase
{
    use FreshDatabase;

    public function test_search_fallback_and_stale_engine_hits_never_expose_private_jobs(): void
    {
        $public = Job::factory()->create(['title' => 'Laravel specialist']);
        $draft = Job::factory()->draft()->create(['title' => 'Laravel private']);
        $deleted = Job::factory()->create(['title' => 'Laravel removed']);
        $deleted->delete();
        $this->getJson('/api/v1/search/jobs?q=Laravel')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $public->id)->assertJsonPath('meta.backend', 'sql-fallback');
        $this->getJson('/api/v1/search/jobs?q=x')->assertUnprocessable();

        config(['scout.driver' => 'meilisearch', 'recruitment.coordination_store' => 'array']);
        $engine = Mockery::mock(Engine::class);
        $engine->shouldReceive('keys')->once()->andReturn(collect([$draft->id, $deleted->id, $public->id, 999999]));
        $engine->shouldReceive('update')->once()->with(Mockery::on(fn ($models) =>
            array_keys($models->first()->toSearchableArray()) === ['id', 'title', 'description']));
        $engine->shouldReceive('delete')->once()->with(Mockery::on(fn ($models) => $models->first()->id === $draft->id));
        app(EngineManager::class)->extend('meilisearch', fn () => $engine);
        $this->getJson('/api/v1/search/jobs?q=Laravel')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $public->id)->assertJsonPath('meta.backend', 'meilisearch');
        (new SyncPublicJobIndex($public->id))->handle();
        (new SyncPublicJobIndex($draft->id))->handle();
        Queue::fake();
        $public->forceFill(['title' => 'Updated Laravel'])->save();
        Queue::assertPushed(SyncPublicJobIndex::class, fn ($job) => $job->jobId === $public->id);
        $this->artisan('search:reindex-public-jobs')->assertSuccessful();
        Queue::assertPushed(SyncPublicJobIndex::class, fn ($job) => $job->jobId === $deleted->id);
    }

    private function partner(Company $company): void
    {
        config(['recruitment_integrations.partner' => ['enabled' => true, 'company_id' => $company->id,
            'url' => 'https://partner.example/hooks', 'outgoing_secret' => str_repeat('o', 32),
            'incoming_secret' => str_repeat('i', 32)]]);
    }

    private function incoming(array $payload, ?string $timestamp = null, ?string $signature = null)
    {
        $body = json_encode($payload);
        $timestamp ??= (string) now()->timestamp;
        return $this->call('POST', '/api/v1/webhooks/partner', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_JOBPORTAL_TIMESTAMP' => $timestamp,
            'HTTP_X_JOBPORTAL_SIGNATURE' => $signature ?? PartnerWebhook::signature(str_repeat('i', 32), $timestamp, $body),
        ], $body);
    }

    public function test_webhook_transaction_retry_signature_deduplication_and_recovery(): void
    {
        $company = Company::factory()->create();
        $this->partner($company);
        $other = Company::factory()->create();
        $service = app(PartnerWebhook::class);
        $service->record(new JobPublished(123, $other->id));
        DB::beginTransaction();
        $service->record(new JobPublished(123, $company->id));
        DB::rollBack();
        $this->assertDatabaseCount('partner_webhook_deliveries', 0);
        $service->record(new JobPublished(123, $company->id));
        $delivery = DB::table('partner_webhook_deliveries')->first();
        Http::preventStrayRequests();
        Http::fake(['https://partner.example/hooks' => Http::sequence()->pushStatus(503)->pushStatus(200)->pushStatus(400)]);
        (new DeliverPartnerWebhook($delivery->id))->handle();
        $this->assertDatabaseHas('partner_webhook_attempts', ['delivery_id' => $delivery->id, 'attempt' => 1, 'result' => 'retry']);
        $this->travel(61)->seconds();
        (new DeliverPartnerWebhook($delivery->id))->handle();
        $this->assertDatabaseHas('partner_webhook_attempts', ['delivery_id' => $delivery->id, 'attempt' => 2, 'result' => 'delivered']);
        Http::assertSent(fn ($request) => $request->body() === $delivery->body
            && $request->hasHeader('X-JobPortal-Signature', PartnerWebhook::signature(str_repeat('o', 32),
                $request->header('X-JobPortal-Timestamp')[0], $delivery->body)));
        $payload = ['event_id' => (string) Str::uuid(), 'type' => 'job.acknowledged', 'delivery_id' => $delivery->id];
        $this->incoming($payload, signature: 'bad')->assertUnauthorized();
        $this->incoming($payload, (string) (now()->timestamp - 301))->assertUnauthorized();
        $this->incoming($payload)->assertOk()->assertJsonPath('data.duplicate', false);
        $this->incoming($payload)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->incoming($payload + ['changed' => true])->assertConflict();
        $this->assertDatabaseCount('partner_webhook_receipts', 1);
        $this->assertNotNull(DB::table('partner_webhook_deliveries')->where('id', $delivery->id)->value('acknowledged_at'));
        $this->incoming(['event_id' => (string) Str::uuid(), 'type' => 'job.acknowledged', 'delivery_id' => (string) Str::uuid()])->assertNotFound();

        $service->record(new JobPublished(124, $company->id));
        $failed = DB::table('partner_webhook_deliveries')->where('id', '!=', $delivery->id)->first();
        (new DeliverPartnerWebhook($failed->id))->handle();
        $this->assertNotNull(DB::table('partner_webhook_deliveries')->where('id', $failed->id)->value('failed_at'));
        Queue::fake();
        $this->artisan('webhooks:dispatch', ['--retry' => $failed->id])->assertSuccessful();
        Queue::assertPushed(DeliverPartnerWebhook::class, fn ($job) => $job->deliveryId === $failed->id);
    }

    public function test_calendar_oauth_refresh_sync_cancellation_and_tenant_revocation(): void
    {
        $this->withoutVite();
        config(['recruitment.coordination_store' => 'array', 'recruitment_integrations.calendar' => [
            'enabled' => true, 'client_id' => 'demo-client', 'client_secret' => 'demo-secret',
            'redirect_uri' => 'https://portal.example/security/calendar/callback',
        ]]);
        $company = Company::factory()->create();
        $recruiter = User::factory()->create();
        $company->users()->attach($recruiter->id, ['role' => 'recruiter', 'status' => 'active']);
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);
        $application = JobApplication::factory()->for($job)->for(User::factory()->create(), 'user')
            ->create(['status' => ApplicationStatus::Shortlisted]);
        $this->actingAs($recruiter)->withSession(['auth.password_confirmed_at' => time()]);
        $this->postJson(route('interviews.store', $application), [
            'starts_at' => now()->addDay()->utc()->format('Y-m-d\TH:iP'), 'timezone' => 'UTC',
            'duration' => 30, 'location' => 'Private room',
        ])->assertRedirect();
        $interview = $application->interviews()->firstOrFail();
        $this->post(route('security.calendar.connect'))->assertRedirect();
        $intent = session('calendar.intent');
        $this->get(route('security.calendar.callback', ['state' => 'bad', 'code' => 'code']))->assertForbidden();
        $this->assertDatabaseCount('google_calendar_connections', 0);
        $this->post(route('security.calendar.connect'))->assertRedirect();
        $intent = session('calendar.intent');
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'refresh',
                'token_type' => 'Bearer', 'scope' => GoogleCalendarClient::SCOPE, 'expires_in' => 3600]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'google-identity']),
        ]);
        $this->get(route('security.calendar.callback', ['state' => $intent['state'], 'code' => 'code']))->assertRedirect(route('security.calendar.index'));
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['code_verifier'] === $intent['verifier']);
        $connection = GoogleCalendarConnection::findOrFail($recruiter->id);
        $this->assertSame('refresh', $connection->refresh_token);
        $this->assertNotSame('refresh', DB::table('google_calendar_connections')->value('refresh_token'));
        $this->get(route('security.calendar.index'))->assertOk();
        $sync = app(InterviewCalendarSync::class);
        $sync->request($recruiter, $interview);
        $row = DB::table('interview_calendar_syncs')->first();
        $id = $row->event_id;
        $client = app(GoogleCalendarClient::class);
        $base = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';
        Http::fake([
            $base.'/'.$id => Http::response([], 404),
            $base.'?*' => Http::response(['id' => $id]),
        ]);
        $sync->run($interview->id, $client);
        $this->assertDatabaseHas('interview_calendar_syncs', ['interview_id' => $interview->id, 'synced_revision' => 1, 'next_attempt_at' => null]);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['id'] === $id
            && $request['summary'] === 'JobPortal interview' && !isset($request['attendees']));
        $connection->forceFill(['expires_at' => now()->subMinute()])->saveOrFail();
        DB::transaction(fn () => InterviewRecords::write($interview, $recruiter, 'rescheduled', [
            'starts_at' => $interview->starts_at->addHour(), 'ends_at' => $interview->ends_at->addHour(),
        ]));
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'new-access', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            $base.'/'.$id.'?*' => Http::response(['id' => $id]),
            $base.'/'.$id => Http::response(['id' => $id, 'extendedProperties' => ['private' => ['jobportal_sync' => $id]]]),
        ]);
        $sync->run($interview->id, $client);
        $this->assertDatabaseHas('interview_calendar_syncs', ['synced_revision' => 2, 'next_attempt_at' => null]);
        $this->assertSame('new-access', $connection->fresh()->access_token);
        Http::assertSent(fn ($request) => $request->method() === 'PATCH' && $request->hasHeader('Authorization', 'Bearer new-access'));
        DB::transaction(fn () => InterviewRecords::cancel($interview, $recruiter, 'cancelled'));
        $sync->run($interview->id, $client);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE');
        $sync->request($recruiter, $interview);
        $company->users()->updateExistingPivot($recruiter->id, ['status' => 'suspended']);
        Http::fake();
        $sync->run($interview->id, $client);
        Http::assertNothingSent();
        $this->assertDatabaseHas('interview_calendar_syncs', ['last_error' => 'authorization_or_connection_required']);
    }
}
