<?php

namespace Tests\Feature;

use App\Actions\JobLifecycle;
use App\Enums\JobStatus;
use App\Events\JobExpired;
use App\Jobs\GenerateRecruitmentReport;
use App\Jobs\SendRecruitmentDigest;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\RecruitmentReport;
use App\Models\User;
use App\Notifications\DailyRecruitmentDigest;
use App\Notifications\RecruitmentReportReady;
use App\Services\CompanyRecruitmentQueries;
use App\Services\RecruitmentNotificationDelivery;
// use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\FreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class RecruitmentSchedulingTest extends TestCase
{
    // use DatabaseMigrations;
    use FreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'queue.default' => 'database',
            'queue.batching.database' => config('database.default'),
            'queue.failed.database' => config('database.default'),
            'queue.connections.database.after_commit' => true,
            'cache.default' => 'database',
            'recruitment.coordination_store' => 'database',
        ]);
        Storage::fake('private');
    }

    private function job(User $owner, array $attributes = []): Job
    {
        return Job::factory()->for(Employer::factory()->for($owner))->create($attributes);
    }

    private function work(string $queue): void
    {
        $this->assertSame(0, Artisan::call('queue:work', [
            'connection' => 'database', '--queue' => $queue, '--once' => true, '--sleep' => 0,
            '--timeout' => 75, '--tries' => 5,
        ]));
    }

    public function test_expiry_waits_for_commit_and_is_idempotent(): void
    {
        $job = $this->job(User::factory()->create(), [
            'published_at' => now()->subDays(2), 'expires_at' => now()->subDay(),
        ]);
        $future = $this->job(User::factory()->create(), ['expires_at' => now()->addDay()]);
        $count = 0;
        Event::listen(JobExpired::class, function () use (&$count) {
            $this->assertSame(0, DB::transactionLevel());
            $count++;
        });
        DB::beginTransaction();
        try {
            $this->assertTrue(app(JobLifecycle::class)->expire($job->id));
            $this->assertSame(0, $count);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(JobStatus::Published, $job->fresh()->status);
        $this->assertFalse(Job::publiclyVisible()->whereKey($job->id)->exists());
        $this->artisan('jobs:expire')->assertSuccessful();
        $this->artisan('jobs:expire')->assertSuccessful();
        $this->assertSame(JobStatus::Expired, $job->fresh()->status);
        $this->assertSame(JobStatus::Published, $future->fresh()->status);
        $this->assertSame(1, $count);
    }

    public function test_digest_worker_deduplicates_and_checks_revocation_and_preferences(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $company = $job->company()->firstOrFail();
        $other = User::factory()->create();
        $foreign = $this->job(User::factory()->create());
        $company->users()->attach($other->id, ['role' => 'recruiter', 'status' => 'active']);
        foreach ([$owner, $other] as $user) {
            $user->forceFill(['recruitment_digest_enabled' => true])->saveOrFail();
        }
        $day = now('UTC')->subDay()->toDateString();
        JobApplication::factory()->for($job)->create(['created_at' => $day.' 12:00:00']);
        JobApplication::factory()->for($foreign)->count(2)->create(['created_at' => $day.' 12:00:00']);
        $this->artisan('jobs:dispatch-digests', ['--date' => $day])->assertSuccessful();
        $this->artisan('jobs:dispatch-digests', ['--date' => $day])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 2);
        $company->memberships()->where('user_id', $other->id)->update(['status' => 'suspended']);
        $this->work('notifications');
        $this->work('notifications');
        $this->assertFalse($other->notifications()->exists());
        $digest = $owner->notifications()->sole();
        $this->assertSame(DailyRecruitmentDigest::class, $digest->type);
        $this->assertSame(1, $digest->data['new_applications']);
        // Replay after unique middleware releases its lock: stable DB key wins.
        $this->artisan('jobs:dispatch-digests', ['--date' => $day])->assertSuccessful();
        $this->work('notifications');
        $this->assertCount(1, $owner->notifications()->get());

        $owner->forceFill(['recruitment_digest_enabled' => false])->saveOrFail();
        $newDay = now('UTC')->subDays(2)->toDateString();
        (new SendRecruitmentDigest($company->id, $owner->id, $newDay))->handle(app(RecruitmentNotificationDelivery::class));
        $this->assertCount(1, $owner->notifications()->get());
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_preference_is_always_self_scoped_and_optional_for_existing_clients(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $payload = ['name' => $owner->name, 'email' => $owner->email];
        $this->actingAs($owner)->patch(route('profile.update'), $payload + [
            'recruitment_digest_enabled' => '1', 'user_id' => $other->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($owner->fresh()->recruitment_digest_enabled);
        $this->assertFalse($other->fresh()->recruitment_digest_enabled);
        $this->patch(route('profile.update'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($owner->fresh()->recruitment_digest_enabled);
        $this->patch(route('profile.update'), $payload + ['recruitment_digest_enabled' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($owner->fresh()->recruitment_digest_enabled);
    }

    public function test_batch_denies_foreign_company_and_runs_chains_with_retry(): void
    {
        $owner = User::factory()->create();
        $first = $this->job($owner);
        $second = $this->job(User::factory()->create());
        $company = $second->company()->firstOrFail();
        $options = ['--actor-id' => $owner->id, '--company-id' => [$first->company_id, $second->company_id]];
        $this->artisan('jobs:batch-reports', $options)->assertFailed();
        $this->assertDatabaseCount('recruitment_reports', 0);
        $company->users()->attach($owner->id, ['role' => 'recruiter', 'status' => 'active']);
        $this->artisan('jobs:batch-reports', $options)->assertSuccessful();
        $batch = DB::table('job_batches')->sole();
        $this->assertSame(4, (int) $batch->total_jobs);
        $this->assertDatabaseCount('jobs', 2);

        $this->mock(CompanyRecruitmentQueries::class)->shouldReceive('companyCounts')->once()
            ->andThrow(new RuntimeException('Simulated transient failure'));
        $this->work('reports');
        $this->app->forgetInstance(CompanyRecruitmentQueries::class);
        $this->assertDatabaseCount('failed_jobs', 0);
        DB::table('jobs')->update(['available_at' => now()->timestamp]);
        for ($i = 0; $i < 4; $i++) {
            $this->work('reports');
        }
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(0, Bus::findBatch($batch->id)->pendingJobs);
        $this->assertSame(2, RecruitmentReport::where('status', 'completed')->count());
        $this->assertSame(2, $owner->notifications()->where('type', RecruitmentReportReady::class)->count());
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_cleanup_removes_only_expired_and_abandoned_reports_and_replay_cannot_restore_them(): void
    {
        $owner = User::factory()->create();
        $job = $this->job($owner);
        $make = fn (array $attributes) => RecruitmentReport::forceCreate([
            'company_id' => $job->company_id, 'requested_by' => $owner->id, ...$attributes,
        ]);
        $old = $make(['status' => 'completed', 'completed_at' => now()->subDays(8)]);
        $recent = $make(['status' => 'completed', 'completed_at' => now()->subDay()]);
        $active = $make(['status' => 'processing', 'run_token' => (string) Str::uuid()]);
        $oldPath = "reports/recruitment/{$old->id}/".Str::uuid().'.csv';
        $recentPath = "reports/recruitment/{$recent->id}/".Str::uuid().'.csv';
        $activePath = "reports/recruitment/{$active->id}/{$active->run_token}.csv";
        $orphan = "reports/recruitment/{$active->id}/".Str::uuid().'.csv';
        $cv = 'cvs/keep.pdf';
        $old->forceFill(['path' => $oldPath])->saveOrFail();
        $recent->forceFill(['path' => $recentPath])->saveOrFail();
        $disk = Storage::disk('private');
        foreach ([$oldPath, $recentPath, $activePath, $orphan, $cv] as $path) {
            $disk->put($path, 'fixture');
            touch($disk->path($path), now()->subDays(2)->timestamp);
        }
        clearstatcache();
        $this->artisan('jobs:cleanup-reports')->assertSuccessful();
        $this->artisan('jobs:cleanup-reports')->assertSuccessful();
        $this->assertSame('expired', $old->fresh()->status);
        $this->assertNull($old->fresh()->path);
        $disk->assertMissing([$oldPath, $orphan]);
        $disk->assertExists([$recentPath, $activePath, $cv]);
        $this->actingAs($owner)->get(route('recruitment-reports.download', $old))->assertNotFound();
        GenerateRecruitmentReport::dispatch($old->id)->onQueue('reports');
        $this->work('reports');
        $this->assertSame('expired', $old->fresh()->status);
    }
}
