<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Status/history columns are existing VARCHAR(20) columns; all new
        // application state values fit without rewriting existing records.
        Schema::create('application_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['job_application_id', 'id']);
        });

        Schema::create('application_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('technical_score');
            $table->unsignedTinyInteger('experience_score');
            $table->unsignedTinyInteger('communication_score');
            $table->string('recommendation', 20);
            $table->text('summary')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['job_application_id', 'reviewer_id']);
            $table->index(['job_application_id', 'id']);
        });
    }

    public function down(): void
    {
        // The earlier application enum cannot interpret new ATS states.
        throw new RuntimeException('Complete ATS migration is forward-only; use a reviewed backup restore/forward repair.');
    }
};
