<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Separate checks permit recovery after MySQL's implicit DDL commits.
        // Run with ALL writers paused until migration and verification finish.
        if (!Schema::hasColumn('job_listings', 'status')) {
            Schema::table('job_listings', fn (Blueprint $table) => $table->string('status', 20)->default('draft'));
        }
        foreach (['published_at', 'closed_at', 'expires_at'] as $column) {
            if (!Schema::hasColumn('job_listings', $column)) {
                Schema::table('job_listings', fn (Blueprint $table) => $table->dateTime($column)->nullable());
            }
        }

        DB::transaction(function () {
            // Archived records stay closed on restore. No deletion or timestamp
            // rewrite of legacy records; closed_at is inferred from deleted_at.
            DB::table('job_listings')->where('status', 'draft')->whereNotNull('deleted_at')
                ->update(['status' => 'closed', 'closed_at' => DB::raw('deleted_at')]);

            // Only listings eligible for the old public catalogue are published.
            // Unresolved or conflicting ownership remains draft and inaccessible.
            $resolved = DB::table('job_listings')->where('status', 'draft')
                ->whereNull('deleted_at')->whereNotNull('company_id')
                ->whereExists(function ($query) {
                    $query->selectRaw('1')->from('companies')
                        ->whereColumn('companies.id', 'job_listings.company_id');
                })->where(function ($query) {
                    $query->whereNull('employer_id')->orWhereExists(function ($legacy) {
                        $legacy->selectRaw('1')->from('employers')
                            ->whereColumn('employers.id', 'job_listings.employer_id')
                            ->whereColumn('employers.company_id', 'job_listings.company_id');
                    });
                });

            $cutover = now();
            (clone $resolved)->whereNotNull('created_at')->where('created_at', '<=', $cutover)
                ->update(['status' => 'published', 'published_at' => DB::raw('created_at')]);
            $resolved->update(['status' => 'published', 'published_at' => $cutover]);
        });

        if (!Schema::hasIndex('job_listings', 'jp_jobs_lifecycle_public_idx')) {
            Schema::table('job_listings', fn (Blueprint $table) =>
                $table->index(['status', 'deleted_at', 'created_at', 'id'], 'jp_jobs_lifecycle_public_idx'));
        }
    }

    public function down(): void
    {
        // Removing lifecycle data would reopen jobs under the old public query.
        // Use a reviewed backup restore/forward repair, not a destructive rollback.
        throw new RuntimeException('Job lifecycle migration is forward-only. Restore a reviewed backup if necessary.');
    }
};