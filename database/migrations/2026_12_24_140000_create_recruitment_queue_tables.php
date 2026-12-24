<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_mail_deliveries', function (Blueprint $table) {
            $table->uuid('delivery_key')->primary();
            $table->foreignId('application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('claim_token')->nullable();
            $table->timestamp('claimed_until')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['application_id', 'recipient_id']);
        });

        Schema::create('recruitment_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->uuid('job_token')->nullable();
            $table->uuid('run_token')->nullable();
            $table->string('path')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'requested_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_reports');
        Schema::dropIfExists('recruitment_mail_deliveries');
    }
};
