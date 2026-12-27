<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 50);
            $table->char('destination_hash', 64);
            $table->text('body');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable()->index();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->string('last_error', 50)->nullable();
            $table->timestamps();
        });
        Schema::create('partner_webhook_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('delivery_id')->constrained('partner_webhook_deliveries')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('result', 50);
            $table->timestamp('created_at');
        });
        Schema::create('partner_webhook_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_id');
            $table->char('body_hash', 64);
            $table->timestamp('received_at');
            $table->unique(['company_id', 'event_id']);
        });
        Schema::create('google_calendar_connections', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('subject_hash', 64);
            $table->unsignedBigInteger('auth_version');
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('interview_calendar_syncs', function (Blueprint $table) {
            $table->foreignId('interview_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_id', 64)->unique();
            $table->unsignedInteger('synced_revision')->default(0);
            $table->timestamp('next_attempt_at')->nullable()->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 50)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['interview_calendar_syncs', 'google_calendar_connections', 'partner_webhook_receipts',
            'partner_webhook_attempts', 'partner_webhook_deliveries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
