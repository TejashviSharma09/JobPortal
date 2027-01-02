<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ai_engine_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('user_id');
            $table->string('feature', 48);
            $table->uuid('request_key');
            $table->string('input_hash', 64);
            $table->text('payload')->nullable();
            $table->longText('result')->nullable();
            $table->string('status', 20)->default('queued');
            $table->timestamps();
            $table->unique(['company_id','user_id','feature','request_key'], 'ai_engine_request_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('ai_engine_requests'); }
};
