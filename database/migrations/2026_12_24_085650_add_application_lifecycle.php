<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Do not silently remove duplicates or replace the existing unique key.
        if (DB::table('job_applications')->select('job_id', 'user_id')
            ->groupBy('job_id', 'user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate applications using jobs:audit-integrity before migrating.');
        }

        $unique = collect(Schema::getIndexes('job_applications'))->contains(fn ($index) =>
            $index['unique'] && $index['columns'] === ['job_id', 'user_id']);
        if (!$unique) {
            throw new RuntimeException('Required unique (job_id, user_id) constraint is missing. Repair Phase 2 integrity first.');
        }

        if (!Schema::hasColumn('job_applications', 'status')) {
            Schema::table('job_applications', fn (Blueprint $table) =>
                $table->string('status', 20)->default('applied'));
        }
        if (!Schema::hasColumn('job_applications', 'withdrawn_at')) {
            Schema::table('job_applications', fn (Blueprint $table) => $table->dateTime('withdrawn_at')->nullable());
        }
        if (!Schema::hasTable('application_status_histories')) {
            Schema::create('application_status_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('job_application_id')->constrained('job_applications')->restrictOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20);
                $table->string('source', 30);
                $table->dateTime('occurred_at');
                $table->index(['job_application_id', 'id'], 'jp_app_history_idx');
            });
        }
        if (!Schema::hasTable('pending_cv_uploads')) {
            Schema::create('pending_cv_uploads', function (Blueprint $table) {
                $table->id();
                $table->string('path')->unique();
                $table->dateTime('created_at');
            });
        }

        // Writers must remain paused throughout rollout/backfill. Preserve the
        // original creation time where known, and do not invent a legacy actor.
        $cutover = now();
        DB::table('job_applications')->select('id', 'created_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('application_status_histories')
                ->whereColumn('application_status_histories.job_application_id', 'job_applications.id'))
            ->chunkById(500, function ($rows) use ($cutover) {
                DB::table('application_status_histories')->insert($rows->map(fn ($row) => [
                    'job_application_id' => $row->id,
                    'actor_id' => null,
                    'from_status' => null,
                    'to_status' => 'applied',
                    'source' => 'legacy_backfill',
                    'occurred_at' => $row->created_at ?? $cutover,
                ])->all());
            });
    }

    public function down(): void
    {
        throw new RuntimeException('Application lifecycle is forward-only; use a reviewed backup restore/forward repair.');
    }
};