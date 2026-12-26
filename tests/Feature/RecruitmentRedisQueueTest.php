<?php

namespace Tests\Feature;

use App\Actions\SubmitJobApplication;
use App\Jobs\SendApplicationConfirmation;
use App\Mail\ApplicationConfirmationMail;
use App\Models\Employer;
use App\Models\Job;
use App\Models\RecruitmentReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecruitmentRedisQueueTest extends TestCase
{
    private bool $redisReady = false;
    private string $prefix;

    protected function setUp(): void
    {
        // Skip before booting/migrating anything unless specifically requested.
        if (getenv('JOBPORTAL_REDIS_TEST') !== '1') {
            $this->markTestSkipped('Opt in with JOBPORTAL_REDIS_TEST=1 and dedicated local Redis.');
        }
        parent::setUp();
        $this->assertTrue($this->app->environment('testing'));
        $this->assertFalse($this->app->configurationIsCached());
        // Deliberately only migrate in-memory SQLite here. Use the separate
        // MySQL runbook for persisted data and separate-process worker tests.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->assertTrue(extension_loaded('redis'), 'Install PhpRedis for integration tests.');
        $this->assertSame('phpredis', config('database.redis.client'));

        // Prefix all Redis keys per test; NEVER clear a shared Redis database.
        $this->prefix = 'jp:test:'.Str::uuid().':';
        foreach (['queue', 'cache', 'queue_locks'] as $name) {
            $this->assertSame('127.0.0.1', config("database.redis.{$name}.host"));
            config(["database.redis.{$name}.prefix" => $this->prefix.$name.':']);
        }
        config([
            'queue.default' => 'redis',
            'queue.connections.redis.connection' => 'queue',
            'queue.connections.redis.after_commit' => true,
            'queue.connections.redis.block_for' => 2,
            'queue.connections.redis.retry_after' => 150,
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'sqlite',
            'cache.default' => 'redis',
            'cache.prefix' => $this->prefix,
            'cache.stores.redis.connection' => 'cache',
            'cache.stores.redis.lock_connection' => 'queue_locks',
            'recruitment.confirmation_mailer' => 'array',
        ]);
        // Reset managers before constructing new connections/stores so the
        // effective prefix and selected DB are from this test's configuration.
        Redis::clearResolvedInstance('redis');
        $this->app->forgetInstance('redis');
        Cache::clearResolvedInstance('cache');
        $this->app->forgetInstance('cache');
        Cache::clearResolvedInstance('cache.store');
        $this->app->forgetInstance('cache.store');
        Queue::clearResolvedInstance('queue');
        $this->app->forgetInstance('queue');

        foreach (['queue', 'cache', 'queue_locks'] as $name) {
            $this->assertSame($this->prefix.$name.':', Redis::connection($name)->client()->getOption(\Redis::OPT_PREFIX));
        }
        $this->assertSame(0, Artisan::call('jobs:redis-check'), Artisan::output());
        $this->redisReady = true;
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        Mail::fake();
        Storage::fake('private');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->redisReady) {
                // Only our randomized prefix and known queues, no FLUSHDB.
                foreach (['notifications', 'reports'] as $queue) {
                    Queue::connection('redis')->clear($queue);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function work(string $queue): void
    {
        $this->assertSame(0, Artisan::call('queue:work', [
            'connection' => 'redis', '--queue' => $queue, '--once' => true,
            '--sleep' => 0, '--timeout' => 75, '--tries' => 5,
        ]));
    }

    public function test_real_redis_worker_processes_notification_and_report_with_replay(): void
    {
        $owner = User::factory()->create();
        $candidate = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $application = app(SubmitJobApplication::class)->execute($candidate, $job, ['expected_salary' => 50000],
            UploadedFile::fake()->create('private.pdf', 50, 'application/pdf'));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame(1, Queue::connection('redis')->size('notifications'));
        Mail::assertNothingSent();

        $this->work('notifications');
        $this->assertSame(0, Queue::connection('redis')->size('notifications'));
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('notifications', 2);
        Mail::assertSent(ApplicationConfirmationMail::class);
        SendApplicationConfirmation::dispatch($application->id, $job->id, $job->company_id,
            $application->statusHistory()->sole()->id)->onQueue('notifications');
        $this->work('notifications');
        $this->assertDatabaseCount('notifications', 2);
        Mail::assertSentCount(1);

        $id = $this->actingAs($owner)->postJson(route('recruitment-reports.store', $job->company_id))
            ->assertAccepted()->json('id');
        $this->assertSame(1, Queue::connection('redis')->size('reports'));
        $this->work('reports');
        $report = RecruitmentReport::findOrFail($id);
        $this->assertSame('completed', $report->status);
        Storage::disk('private')->assertExists($report->path);
        $this->assertSame(0, Queue::connection('redis')->size('reports'));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_disconnect_and_reconnect_preserve_pending_work(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $id = $this->actingAs($owner)->postJson(route('recruitment-reports.store', $job->company_id))
            ->assertAccepted()->json('id');
        $this->assertSame(1, Queue::connection('redis')->size('reports'));
        // Close the client socket and explicitly resolve a fresh connection.
        // This is a reconnect, not a server outage; the runbook tests stop/start.
        Redis::connection('queue')->disconnect();
        Redis::purge('queue');
        $this->assertTrue((bool) Redis::connection('queue')->ping());
        $this->assertSame(1, Queue::connection('redis')->size('reports'));
        $this->work('reports');
        $this->assertSame('completed', RecruitmentReport::findOrFail($id)->status);
    }

    public function test_redis_delayed_retry_after_mail_failure_preserves_notifications(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $candidate = User::factory()->create();
        app(SubmitJobApplication::class)->execute($candidate, $job, ['expected_salary' => 50000],
            UploadedFile::fake()->create('private.pdf', 50, 'application/pdf'));
        config(['recruitment.confirmation_mailer' => 'log']);
        $this->work('notifications');
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame(1, Queue::connection('redis')->size('notifications'));
        Mail::assertNothingSent();

        // Move only this test job's delayed score forward; no sleep or live keys.
        $redis = Redis::connection('queue');
        $key = 'queues:notifications:delayed';
        $members = $redis->zrange($key, 0, -1);
        $this->assertCount(1, $members);
        $redis->zadd($key, now()->timestamp, $members[0]);
        config(['recruitment.confirmation_mailer' => 'array']);
        $this->work('notifications');
        $this->assertSame(0, Queue::connection('redis')->size('notifications'));
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('failed_jobs', 0);
        Mail::assertSentCount(1);
    }

    public function test_small_report_queue_workload_records_measured_throughput(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        // Request once through the authorized route to establish a valid owner
        // and tenant; the remaining reports use the same trusted fixture.
        $ids = [$this->actingAs($owner)->postJson(route('recruitment-reports.store', $job->company_id))
            ->assertAccepted()->json('id')];
        for ($i = 0; $i < 9; $i++) {
            $report = RecruitmentReport::forceCreate([
                'company_id' => $job->company_id, 'requested_by' => $owner->id, 'status' => 'pending',
            ]);
            \App\Jobs\GenerateRecruitmentReport::dispatch($report->id)->onQueue('reports');
            $ids[] = $report->id;
        }
        $this->assertSame(10, Queue::connection('redis')->size('reports'));
        $start = hrtime(true);
        foreach ($ids as $id) {
            $this->work('reports');
        }
        $seconds = max((hrtime(true) - $start) / 1e9, 0.000001);
        $this->assertSame(10, RecruitmentReport::query()->whereIn('id', $ids)->where('status', 'completed')->count());
        $this->assertSame(0, Queue::connection('redis')->size('reports'));
        $this->assertDatabaseCount('failed_jobs', 0);
        fwrite(STDOUT, sprintf("\nRedis report worker: 10 reports in %.3fs (%.2f reports/s)\n", $seconds, 10 / $seconds));
    }
}
