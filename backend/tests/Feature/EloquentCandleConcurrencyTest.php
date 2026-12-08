<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EloquentCandleConcurrencyTest extends TestCase
{
    public function test_two_processes_can_persist_the_same_candle_concurrently(): void
    {
        // Never run this test against the development database.
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame(
            'marketsense_test',
            DB::connection()->getDatabaseName()
        );

        // Ensure the isolated test database has its migrations.
        Artisan::call('migrate', ['--force' => true]);

        $suffix = bin2hex(random_bytes(5));
        $now = now();

        $providerId = DB::table('providers')->insertGetId([
            'code' => 'ct_' . $suffix,
            'name' => 'Concurrency Test Provider',
            'enabled' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $assetId = DB::table('assets')->insertGetId([
            'symbol' => 'CT' . $suffix,
            'name' => 'Concurrency Test Asset',
            'asset_type' => 'stock',
            'base_currency' => 'USD',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $instrumentId = DB::table('market_instruments')->insertGetId([
            'asset_id' => $assetId,
            'provider_id' => $providerId,
            'provider_symbol' => 'CT' . $suffix . '.US',
            'exchange' => 'NASDAQ',
            'instrument_type' => 'stock',
            'quote_currency' => 'USD',
            'active' => true,
            'metadata' => json_encode([]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $timestamp = time();

        $directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'marketsense-candle-' . $suffix;

        mkdir($directory, 0777, true);

        $readyFiles = [
            $directory . DIRECTORY_SEPARATOR . 'worker1.ready',
            $directory . DIRECTORY_SEPARATOR . 'worker2.ready',
        ];

        $goFile = $directory . DIRECTORY_SEPARATOR . 'start.signal';

        $workerPath = base_path(
            'tests/Support/candle_persist_worker.php'
        );

        $this->assertFileExists($workerPath);

        $processes = [];

        try {
            // Start both independent PHP processes.
            foreach ($readyFiles as $readyFile) {
                $command = implode(' ', array_map('escapeshellarg', [
                    PHP_BINARY,
                    $workerPath,
                    (string) $instrumentId,
                    (string) $timestamp,
                    $readyFile,
                    $goFile,
                ]));

                $pipes = [];

                $process = proc_open(
                    $command,
                    [
                        0 => ['pipe', 'r'],
                        1 => ['pipe', 'w'],
                        2 => ['pipe', 'w'],
                    ],
                    $pipes,
                    base_path()
                );

                $this->assertIsResource(
                    $process,
                    'Unable to start a concurrency worker.'
                );

                fclose($pipes[0]);

                $processes[] = [
                    'process' => $process,
                    'stdout' => $pipes[1],
                    'stderr' => $pipes[2],
                ];
            }

            // Wait until both workers have bootstrapped Laravel.
            $deadline = microtime(true) + 20;

            while (
                (!file_exists($readyFiles[0])
                    || !file_exists($readyFiles[1]))
                && microtime(true) < $deadline
            ) {
                usleep(10000);
            }

            $this->assertFileExists(
                $readyFiles[0],
                'Worker 1 did not become ready.'
            );

            $this->assertFileExists(
                $readyFiles[1],
                'Worker 2 did not become ready.'
            );

            // Release both workers together.
            file_put_contents($goFile, 'start');

            $statuses = [];

            foreach ($processes as $index => $worker) {
                $stdout = stream_get_contents($worker['stdout']);
                $stderr = stream_get_contents($worker['stderr']);

                fclose($worker['stdout']);
                fclose($worker['stderr']);

                $exitCode = proc_close($worker['process']);
                $processes[$index]['process'] = null;

                $this->assertSame(
                    0,
                    $exitCode,
                    'Worker failed: ' . $stderr
                );

                $result = json_decode(
                    $stdout,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $this->assertSame(
                    'marketsense_test',
                    $result['database']
                );

                $statuses[] = $result['status'];
            }

            sort($statuses);

            // One process inserts; the other handles the conflict.
            $this->assertSame(
                ['inserted', 'updated'],
                $statuses
            );

            // Both processes must refer to exactly one database row.
            $this->assertSame(
                1,
                DB::table('market_candles')
                    ->where('instrument_id', $instrumentId)
                    ->where('timeframe', '1D')
                    ->where('timestamp', date('Y-m-d H:i:sP', $timestamp))
                    ->count()
            );
        } finally {
            // Release any worker still waiting if the test fails.
            if (!file_exists($goFile)) {
                file_put_contents($goFile, 'start');
            }

            foreach ($processes as $worker) {
                if (is_resource($worker['process'])) {
                    proc_terminate($worker['process']);

                    foreach (['stdout', 'stderr'] as $pipe) {
                        if (is_resource($worker[$pipe])) {
                            fclose($worker[$pipe]);
                        }
                    }

                    proc_close($worker['process']);
                }
            }

            // Remove only this test's records.
            DB::table('market_candles')
                ->where('instrument_id', $instrumentId)
                ->delete();

            DB::table('market_instruments')
                ->where('id', $instrumentId)
                ->delete();

            DB::table('assets')->where('id', $assetId)->delete();
            DB::table('providers')->where('id', $providerId)->delete();

            foreach (array_merge($readyFiles, [$goFile]) as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }

            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
}
