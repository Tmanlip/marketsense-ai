
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instrument_discovery_runs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('provider_code', 30);
            $table->string('category', 30)->nullable();
            $table->string('market', 10)->nullable();

            $table->jsonb('filters')->nullable();

            $table->string('status', 20)->default('queued');

            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('persisted_count')->default(0);

            $table->string('error_code', 100)->nullable();

            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();

            $table->timestamps();

            $table->index(
                ['user_id', 'created_at'],
                'instrument_discovery_runs_user_lookup_index'
            );

            $table->index(
                ['provider_code', 'market', 'status'],
                'instrument_discovery_runs_status_index'
            );
        });

        DB::statement("
            ALTER TABLE instrument_discovery_runs
            ADD CONSTRAINT instrument_discovery_runs_status_valid
            CHECK (status IN ('queued', 'running', 'succeeded', 'failed')),

            ADD CONSTRAINT instrument_discovery_runs_counts_nonnegative
            CHECK (
                total_count >= 0
                AND persisted_count >= 0
                AND persisted_count <= total_count
            ),

            ADD CONSTRAINT instrument_discovery_runs_completion_valid
            CHECK (
                completed_at IS NULL
                OR (
                    started_at IS NOT NULL
                    AND completed_at >= started_at
                )
            ),

            ADD CONSTRAINT instrument_discovery_runs_status_timestamps_valid
            CHECK (
                (status = 'queued' AND started_at IS NULL AND completed_at IS NULL)
                OR
                (status = 'running' AND started_at IS NOT NULL AND completed_at IS NULL)
                OR
                (status IN ('succeeded', 'failed') AND started_at IS NOT NULL AND completed_at IS NOT NULL)
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('instrument_discovery_runs');
    }
};
