<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseQueueCutoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_cutover_requires_empty_pending_and_failed_database_queues(): void
    {
        $this->artisan('jobs:database-queue-status', ['--require-empty' => true])->assertSuccessful();
        $now = now()->timestamp;
        foreach ([
            ['queue' => 'notifications', 'reserved_at' => null, 'available_at' => $now],
            ['queue' => 'reports', 'reserved_at' => null, 'available_at' => $now + 120],
            ['queue' => 'another-queue', 'reserved_at' => $now - 200, 'available_at' => $now],
        ] as $row) {
            DB::table('jobs')->insert($row + ['payload' => '{}', 'attempts' => 0, 'created_at' => $now]);
        }
        $this->artisan('jobs:database-queue-status', ['--require-empty' => true])
            ->expectsOutput('Pending database jobs: 3; failed database jobs: 0')->assertFailed();
        $this->assertDatabaseCount('jobs', 3);

        DB::table('jobs')->delete(); // isolated test data only
        foreach (['database', 'redis'] as $connection) {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(), 'connection' => $connection,
                'queue' => 'reports', 'payload' => '{}', 'exception' => 'test',
                'failed_at' => now(),
            ]);
        }
        $this->artisan('jobs:database-queue-status', ['--require-empty' => true])
            ->expectsOutput('Pending database jobs: 0; failed database jobs: 1')->assertFailed();
        $this->assertDatabaseCount('failed_jobs', 2);
        DB::table('failed_jobs')->where('connection', 'database')->delete();
        $this->artisan('jobs:database-queue-status', ['--require-empty' => true])->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 1);
    }
}
