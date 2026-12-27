<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('job_listings', fn (Blueprint $table) => $table->fullText(['title', 'description'], 'job_listings_search_fulltext'));
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('job_listings', fn (Blueprint $table) => $table->dropFullText('job_listings_search_fulltext'));
        }
    }
};
