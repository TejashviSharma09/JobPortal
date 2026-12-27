<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('verification_revision')->default(1);
            $table->index(['verified_at', 'id']);
        });
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dateTime('moderation_blocked_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('moderation_reason', 500)->nullable();
            $table->unsignedInteger('moderation_revision')->default(1);
            $table->index(['moderation_blocked_at', 'id']);
        });
        Schema::create('job_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('job_listings')->restrictOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 30);
            $table->string('details', 1000)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->string('resolution', 500)->nullable();
            $table->timestamps();
            $table->unique(['job_id', 'reporter_id']);
            $table->index(['status', 'id']);
        });
        Schema::create('audit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visibility', 16);
            $table->string('action', 60);
            $table->string('subject_type', 40);
            $table->string('subject_id', 64);
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at');
            $table->index(['company_id', 'visibility', 'id']);
            $table->index(['visibility', 'id']);
        });
        Schema::table('recruitment_reports', function (Blueprint $table) {
            $table->unsignedSmallInteger('cohort_days')->default(30);
        });
        Schema::table('application_status_histories', function (Blueprint $table) {
            $table->index(['job_application_id', 'to_status', 'occurred_at'], 'jp_history_cohort_idx');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Moderation and audit history are forward-only; use a reviewed backup restore/forward repair.');
    }
};
