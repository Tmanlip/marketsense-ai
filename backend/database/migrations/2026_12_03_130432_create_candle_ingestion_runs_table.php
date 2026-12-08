
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candle_ingestion_runs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('instrument_id')
                ->constrained('market_instruments')
                ->restrictOnDelete();

            $table->string('timeframe', 10);

            $table->string('status', 20)->default('running');

            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();

            $table->timestampTz('requested_from')->nullable();
            $table->timestampTz('requested_to')->nullable();

            $table->unsignedInteger('received_count')->nullable();
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('inserted_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);

            $table->string('error_code', 100)->nullable();

            $table->timestamps();

            $table->index(
                ['instrument_id', 'timeframe', 'started_at'],
                'candle_ingestion_runs_lookup_index'
            );

            $table->index(
                ['instrument_id', 'timeframe', 'status'],
                'candle_ingestion_runs_status_index'
            );
        });

        // Add constraints only after the table has been created.
        DB::statement("
            ALTER TABLE candle_ingestion_runs
            ADD CONSTRAINT candle_ingestion_runs_status_valid
            CHECK (status IN ('running', 'succeeded', 'partial', 'failed')),

            ADD CONSTRAINT candle_ingestion_runs_counts_nonnegative
            CHECK (
                received_count IS NULL OR received_count >= 0
            ),

            ADD CONSTRAINT candle_ingestion_runs_processed_nonnegative
            CHECK (
                processed_count >= 0
                AND inserted_count >= 0
                AND updated_count >= 0
                AND skipped_count >= 0
            ),

            ADD CONSTRAINT candle_ingestion_runs_counts_consistent
            CHECK (
                processed_count = inserted_count + updated_count + skipped_count
                AND (
                    received_count IS NULL
                    OR processed_count <= received_count
                )
            ),

            ADD CONSTRAINT candle_ingestion_runs_requested_range_valid
            CHECK (
                requested_from IS NULL
                OR requested_to IS NULL
                OR requested_to >= requested_from
            ),

            ADD CONSTRAINT candle_ingestion_runs_completion_valid
            CHECK (
                completed_at IS NULL
                OR completed_at >= started_at
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('candle_ingestion_runs');
    }
};
