<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candle_ingestion_runs', function (Blueprint $table) {
            $table->unsignedInteger('rejected_count')
                ->default(0)
                ->after('skipped_count');
        });

        DB::statement("
            ALTER TABLE candle_ingestion_runs
            ADD CONSTRAINT candle_ingestion_runs_rejected_nonnegative
            CHECK (rejected_count >= 0),

            ADD CONSTRAINT candle_ingestion_runs_counts_with_rejections_consistent
            CHECK (
                received_count IS NULL
                OR processed_count + rejected_count <= received_count
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE candle_ingestion_runs
            DROP CONSTRAINT IF EXISTS
                candle_ingestion_runs_counts_with_rejections_consistent,
            DROP CONSTRAINT IF EXISTS
                candle_ingestion_runs_rejected_nonnegative
        ");

        Schema::table('candle_ingestion_runs', function (Blueprint $table) {
            $table->dropColumn('rejected_count');
        });
    }
};
