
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
        Schema::create('assets', function (Blueprint $table) {
            $table->id();

            // Asset's primary symbol.
            $table->string('symbol', 30);

            // Full asset name.
            $table->string('name', 150);

            // Examples: stock, cryptocurrency, etf, commodity.
            $table->string('asset_type', 30);

            // Asset's base currency, where applicable.
            $table->string('base_currency', 10)->nullable();

            // Prevent duplicate asset identities of the same type.
            $table->unique(
                ['symbol', 'asset_type'],
                'assets_symbol_type_unique'
            );

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};