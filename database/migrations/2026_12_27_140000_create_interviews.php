<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained()->restrictOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('interviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16)->default('scheduled');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone', 64);
            $table->string('location', 500);
            $table->unsignedInteger('revision')->default(1);
            $table->dateTime('reminder_due_at');
            $table->dateTime('reminded_at')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('feedback_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('feedback')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['job_application_id', 'status']);
            $table->index(['candidate_id', 'status', 'starts_at']);
            $table->index(['interviewer_id', 'status', 'starts_at']);
            $table->index(['status', 'reminded_at', 'reminder_due_at']);
        });
        Schema::create('interview_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->unsignedInteger('revision');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone', 64);
            $table->dateTime('occurred_at');
            $table->unique(['interview_id', 'revision']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Interview history migration is forward-only; use a reviewed backup restore/forward repair.');
    }
};
