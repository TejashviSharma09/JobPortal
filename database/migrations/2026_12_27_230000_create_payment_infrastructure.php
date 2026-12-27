<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
        });
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('job_id')->constrained('job_listings')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('request_key');
            $table->string('gateway', 24);
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('days');
            $table->string('status', 24)->default('creating');
            $table->string('external_id', 191)->nullable();
            $table->string('transaction_id', 191)->nullable();
            $table->char('processor_transaction_key', 64)->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->text('qr_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->boolean('review_required')->default(false);
            $table->timestamp('reconcile_after')->nullable()->index();
            $table->unsignedSmallInteger('reconcile_attempts')->default(0);
            $table->string('last_error', 64)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'request_key']);
            $table->unique(['gateway', 'external_id']);
            $table->unique(['gateway', 'transaction_id']);
        });
        Schema::create('payment_transaction_states', function (Blueprint $table) {
            $table->char('processor_key', 64)->primary();
            $table->boolean('review_required')->default(false);
            $table->dateTime('updated_at');
        });
        Schema::create('payment_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 24);
            $table->string('event_id', 191);
            $table->char('body_hash', 64);
            $table->foreignUuid('order_id')->nullable()->constrained('payment_orders')->restrictOnDelete();
            $table->dateTime('processed_at');
            $table->unique(['gateway', 'event_id']);
        });
        Schema::create('payment_grants', function (Blueprint $table) {
            $table->foreignUuid('order_id')->primary()->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('job_id')->constrained('job_listings')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('created_at');
        });
        Schema::table('job_listings', fn (Blueprint $table) => $table->timestamp('featured_until')->nullable());
    }
    public function down(): void
    {
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropColumn('featured_until'));
        Schema::dropIfExists('payment_grants');
        Schema::dropIfExists('payment_receipts');
        Schema::dropIfExists('payment_transaction_states');
        Schema::dropIfExists('payment_orders');
        Schema::dropIfExists('payment_settings');
    }
};
