<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('salary_min', 14, 2)->nullable();
            $table->decimal('salary_max', 14, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('salary_period', 20)->nullable();
            $table->string('employment_type', 30)->nullable();
            $table->string('work_arrangement', 20)->nullable();
        });

        Schema::table('job_applications', function (Blueprint $table) {
            $table->foreignId('resume_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('expected_salary_amount', 14, 2)->nullable();
            $table->char('expected_salary_currency', 3)->nullable();
            $table->string('expected_salary_period', 20)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resume_id');
            $table->dropColumn([
                'expected_salary_amount', 'expected_salary_currency', 'expected_salary_period',
            ]);
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
            $table->dropConstrainedForeignId('category_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn([
                'salary_min', 'salary_max', 'currency', 'salary_period',
                'employment_type', 'work_arrangement',
            ]);
        });
    }
};
