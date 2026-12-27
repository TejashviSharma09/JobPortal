<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_skills', function (Blueprint $table) {
            $table->foreignId('job_id')->constrained('job_listings')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->primary(['job_id', 'skill_id']);
            $table->index(['skill_id', 'job_id']);
        });
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('filters');
            $table->boolean('alerts_enabled')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->dateTime('last_checked_at');
            $table->dateTime('next_alert_at')->nullable();
            $table->unsignedInteger('last_match_count')->nullable();
            $table->timestamps();
            $table->index(['alerts_enabled', 'next_alert_at', 'id']);
            $table->index(['user_id', 'id']);
        });
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->boolean('recommendations_enabled')->default(false);
            $table->dateTime('recommendations_generated_at')->nullable();
            $table->string('recommendations_signature', 64)->nullable();
        });
        Schema::create('candidate_job_recommendations', function (Blueprint $table) {
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained('job_listings')->cascadeOnDelete();
            $table->unsignedSmallInteger('score');
            $table->primary(['candidate_profile_id', 'job_id']);
            $table->index('job_id');
        });
        Schema::table('job_listings', function (Blueprint $table) {
            $table->index(['status', 'work_arrangement', 'published_at'], 'jobs_arrangement_search_idx');
            $table->index(['currency', 'salary_period', 'salary_min', 'salary_max'], 'jobs_structured_salary_idx');
        });
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->index(['visibility', 'location_id', 'experience_months'], 'candidate_search_idx');
            $table->index(['recommendations_enabled', 'recommendations_generated_at'], 'candidate_recommendations_due_idx');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Discovery data migration is forward-only; use a reviewed backup restore/forward repair.');
    }
};
