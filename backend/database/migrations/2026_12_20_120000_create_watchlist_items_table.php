<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watchlist_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('market_instrument_id')
                ->constrained('market_instruments')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(
                ['user_id', 'market_instrument_id'],
                'watchlist_items_user_instrument_unique'
            );
            $table->index(
                ['user_id', 'created_at'],
                'watchlist_items_user_created_at_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watchlist_items');
    }
};
