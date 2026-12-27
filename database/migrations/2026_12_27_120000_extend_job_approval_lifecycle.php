<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing publications and archived records retain their current status.
        Schema::table('job_listings', function (Blueprint $table) {
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->uuid('review_version')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->dateTime('scheduled_publish_at')->nullable();
            $table->index(['status', 'scheduled_publish_at', 'id'], 'jp_jobs_due_publish_idx');
        });
    }

    public function down(): void
    {
        // Old code cannot interpret the new status values. A rollback must be
        // planned with a reviewed backup or forward repair, not silently reopen jobs.
        throw new RuntimeException('Job approval lifecycle migration is forward-only.');
    }
};
