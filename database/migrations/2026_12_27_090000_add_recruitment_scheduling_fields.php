<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('recruitment_digest_enabled')->default(false);
        });
        Schema::table('job_listings', function (Blueprint $table) {
            $table->index(['status', 'expires_at', 'id'], 'jp_jobs_expiry_scan_idx');
        });
        Schema::table('recruitment_reports', function (Blueprint $table) {
            $table->index(['status', 'completed_at', 'id'], 'jp_reports_retention_idx');
            $table->index('path', 'jp_reports_path_idx');
        });
    }

    public function down(): void
    {
        Schema::table('recruitment_reports', function (Blueprint $table) {
            $table->dropIndex('jp_reports_path_idx');
            $table->dropIndex('jp_reports_retention_idx');
        });
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropIndex('jp_jobs_expiry_scan_idx'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('recruitment_digest_enabled'));
    }
};
