<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employers', 'company_id')) {
            Schema::table('employers', function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            });
        }

        // New company jobs do not need a legacy employer row.
        $this->changeLegacyEmployerNullable(true);
    }

    public function down(): void
    {
        if (DB::table('employers')->whereNotNull('company_id')->exists()
            || DB::table('job_listings')->whereNull('employer_id')->exists()) {
            throw new RuntimeException('Company cutover data exists. Restore a verified backup or use a forward repair; rollback would lose mapping data.');
        }

        $this->changeLegacyEmployerNullable(false);

        Schema::table('employers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
    private function changeLegacyEmployerNullable(bool $nullable): void
    {
        // MySQL/MariaDB may reject MODIFY on a referenced column. Recreate the
        // existing restrictive FK while writes are paused; inspect partial DDL
        // on failure before retrying. SQLite uses Laravel's table rebuild.
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        $foreign = collect(Schema::getForeignKeys('job_listings'))->first(
            fn ($key) => $key['columns'] === ['employer_id'] && $key['foreign_table'] === 'employers'
        );
        if ($mysql && $foreign) {
            Schema::table('job_listings', fn (Blueprint $table) => $table->dropForeign($foreign['name']));
        }

        Schema::table('job_listings', fn (Blueprint $table) =>
            $table->unsignedBigInteger('employer_id')->nullable($nullable)->change());

        $retained = collect(Schema::getForeignKeys('job_listings'))->contains(
            fn ($key) => $key['columns'] === ['employer_id'] && $key['foreign_table'] === 'employers'
        );
        if (!$retained) {
            Schema::table('job_listings', fn (Blueprint $table) =>
                $table->foreign('employer_id')->references('id')->on('employers')->restrictOnDelete());
        }
    }
};