<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const JOB_INDEXES = [
        'jp_jobs_public_idx' => ['deleted_at', 'created_at', 'id'],
        'jp_jobs_category_idx' => ['deleted_at', 'category', 'created_at', 'id'],
        'jp_jobs_employer_idx' => ['employer_id', 'created_at', 'id'],
        'jp_jobs_company_idx' => ['company_id', 'created_at', 'id'],
    ];

    private const APPLICATION_INDEXES = [
        'jp_apps_user_idx' => ['user_id', 'created_at', 'id'],
        'jp_apps_job_user_idx' => ['job_id', 'user_id'],
        'jp_apps_job_cursor_idx' => ['job_id', 'id'],
    ];

    public function up(): void
    {
        $this->addIndexes('job_listings', self::JOB_INDEXES);
        $this->addIndexes('job_applications', self::APPLICATION_INDEXES);
    }

    public function down(): void
    {
        // InnoDB can remove automatically created FK indexes when a new index
        // covers the same prefix. Restore FK support before dropping these indexes.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->ensureForeignKeyIndex('job_listings', 'employer_id', self::JOB_INDEXES);
            $this->ensureForeignKeyIndex('job_listings', 'company_id', self::JOB_INDEXES);
            $this->ensureForeignKeyIndex('job_applications', 'user_id', self::APPLICATION_INDEXES);
            $this->ensureForeignKeyIndex('job_applications', 'job_id', self::APPLICATION_INDEXES);
        }

        $this->dropIndexes('job_applications', self::APPLICATION_INDEXES);
        $this->dropIndexes('job_listings', self::JOB_INDEXES);
    }

    private function addIndexes(string $name, array $indexes): void
    {
        Schema::table($name, function (Blueprint $table) use ($indexes) {
            foreach ($indexes as $index => $columns) {
                $table->index($columns, $index);
            }
        });
    }

    private function dropIndexes(string $name, array $indexes): void
    {
        Schema::table($name, function (Blueprint $table) use ($indexes) {
            foreach (array_keys($indexes) as $index) {
                $table->dropIndex($index);
            }
        });
    }

    private function ensureForeignKeyIndex(string $table, string $column, array $dropping): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (!isset($dropping[$index['name']]) && ($index['columns'][0] ?? null) === $column) {
                return;
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table, $column) {
            $blueprint->index($column, $table.'_'.$column.'_fk_support');
        });
    }
};