<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('employers')->select('user_id')->whereNotNull('user_id')
            ->groupBy('user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Duplicate legacy employer owners exist. Review ownership mappings before migrating.');
        }

        // The legacy HasOne contract; does not restrict memberships in many companies.
        if (!Schema::hasIndex('employers', 'jp_employers_owner_unique')) {
            Schema::table('employers', function (Blueprint $table) {
                $table->unique('user_id', 'jp_employers_owner_unique');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasIndex('employers', 'jp_employers_owner_unique')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $hasSupport = collect(Schema::getIndexes('employers'))->contains(
                fn ($index) => $index['name'] !== 'jp_employers_owner_unique'
                    && ($index['columns'][0] ?? null) === 'user_id',
            );

            if (!$hasSupport) {
                Schema::table('employers', function (Blueprint $table) {
                    $table->index('user_id', 'jp_employers_owner_fk_support');
                });
            }
        }

        Schema::table('employers', function (Blueprint $table) {
            $table->dropUnique('jp_employers_owner_unique');
        });
    }
};