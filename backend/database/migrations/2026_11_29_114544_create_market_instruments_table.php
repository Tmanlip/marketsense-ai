
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('market_instruments', function (Blueprint $table) {
            $table->id();

            // Underlying asset.
            $table->foreignId('asset_id')
                ->constrained('assets')
                ->restrictOnDelete();

            // Data provider responsible for this instrument.
            $table->foreignId('provider_id')
                ->constrained('providers')
                ->restrictOnDelete();

            // Actual symbol used by the provider API.
            $table->string('provider_symbol', 50);

            // Exchange or trading venue.
            $table->string('exchange', 50)->nullable();

            // Examples: stock, crypto_pair, etf, future.
            $table->string('instrument_type', 30);

            // Currency used to quote this instrument.
            $table->string('quote_currency', 10)->nullable();

            // Whether this instrument is currently available.
            $table->boolean('active')->default(true);

            // Provider-specific metadata.
            $table->jsonb('metadata')->nullable();

            // A provider symbol must be unique within its provider.
            $table->unique(
                ['provider_id', 'provider_symbol'],
                'market_instruments_provider_symbol_unique'
            );

            // Useful for finding instruments belonging to an asset.
            $table->index('asset_id');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('market_instruments');
    }
};
