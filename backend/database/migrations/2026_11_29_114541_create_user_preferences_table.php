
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
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();

            // Each user has exactly one preference record.
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();

            // Default display currency.
            $table->string('base_currency', 3)->default('MYR');

            // Application timezone for displaying dates and times.
            $table->string('timezone')->default('Asia/Kuala_Lumpur');

            // Examples: conservative, moderate, aggressive.
            $table->string('risk_profile', 30)->nullable();

            // Supported horizons: 1h, 4h, 1d, 7d, 30d, 90d.
            $table->string('default_horizon', 10)->default('1d');

            // Flexible notification preferences.
            $table->jsonb('notification_settings')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
    }
};
