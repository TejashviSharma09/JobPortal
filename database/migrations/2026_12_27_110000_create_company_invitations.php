<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->char('email_key', 64);
            // Only one outstanding invitation per exact email and company.
            // Terminal records clear this nullable key; history is retained.
            $table->char('pending_key', 64)->nullable();
            $table->string('role', 20);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('mail_sent_at')->nullable();
            $table->uuid('mail_claim_token')->nullable();
            $table->timestamp('mail_claimed_until')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'pending_key']);
            $table->index(['email_key', 'pending_key', 'expires_at']);
            $table->index(['company_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_invitations');
    }
};
