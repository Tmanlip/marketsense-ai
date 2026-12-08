
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('market_candles', function (Blueprint $table) {
            $table->id();

            // Instrument associated with this candle.
            $table->foreignId('instrument_id')
                ->constrained('market_instruments')
                ->restrictOnDelete();

            // Examples: 1m, 5m, 15m, 1h, 4h, 1d.
            $table->string('timeframe', 10);

            // Candle opening time, stored with timezone information.
            $table->timestampTz('timestamp');

            // OHLC prices: high precision financial values.
            $table->decimal('open', 24, 10);
            $table->decimal('high', 24, 10);
            $table->decimal('low', 24, 10);
            $table->decimal('close', 24, 10);

            // Trading volume.
            $table->decimal('volume', 30, 10)->nullable();

            // Incomplete candles must not be treated as finalized.
            $table->boolean('is_complete')->default(false);

            // Original provider data, when available.
            $table->jsonb('source_payload')->nullable();

            // Candle records are treated as historical observations.
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->nullable();

            // Prevent duplicate candles for the same instrument and timeframe.
            $table->unique(
                ['instrument_id', 'timeframe', 'timestamp'],
                'market_candles_instrument_time_unique'
            );

            // Supports historical candle retrieval and chart queries.
            /*$table->index(
                ['instrument_id', 'timeframe', 'timestamp'],
                'market_candles_lookup_index'
            );*/
        });

        // Enforce valid OHLC relationships at database level.
        DB::statement("
            ALTER TABLE market_candles
            ADD CONSTRAINT market_candles_ohlc_valid_check
            CHECK (
                high >= low
                AND high >= open
                AND high >= close
                AND low <= open
                AND low <= close
            ),
            ADD CONSTRAINT market_candles_volume_valid_check
            CHECK (
                volume IS NULL OR volume >= 0
            )
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('market_candles');
    }
};
