<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProviderSeeder extends Seeder
{
    /**
     * Seed the market data providers.
     */
    public function run(): void
    {
        $now = now();

        $providers = [
            [
                'code' => 'moomoo',
                'name' => 'Moomoo',
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'luno',
                'name' => 'Luno',
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('providers')->upsert(
            $providers,
            ['code'],
            ['name', 'enabled', 'updated_at']
        );
    }
}
