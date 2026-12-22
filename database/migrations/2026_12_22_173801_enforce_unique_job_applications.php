<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('job_applications')->select('job_id', 'user_id')
            ->groupBy('job_id', 'user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Duplicate applications exist. Run jobs:audit-integrity and resolve them before migrating.');
        }

        // Add the stronger index first. MySQL DDL can partially commit;
        // these checks also allow a retry after index creation succeeds.
        if (!Schema::hasIndex('job_applications', 'jp_apps_job_user_unique')) {
            Schema::table('job_applications', function (Blueprint $table) {
                $table->unique(['job_id', 'user_id'], 'jp_apps_job_user_unique');
            });
        }

        if (Schema::hasIndex('job_applications', 'jp_apps_job_user_idx')) {
            Schema::table('job_applications', function (Blueprint $table) {
                $table->dropIndex('jp_apps_job_user_idx');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasIndex('job_applications', 'jp_apps_job_user_idx')) {
            Schema::table('job_applications', function (Blueprint $table) {
                $table->index(['job_id', 'user_id'], 'jp_apps_job_user_idx');
            });
        }

        if (Schema::hasIndex('job_applications', 'jp_apps_job_user_unique')) {
            Schema::table('job_applications', function (Blueprint $table) {
                $table->dropUnique('jp_apps_job_user_unique');
            });
        }
    }
};