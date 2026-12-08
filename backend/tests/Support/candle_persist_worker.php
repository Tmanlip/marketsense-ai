<?php

declare(strict_types=1);

use App\Services\MarketData\DTOs\NormalizedCandle;
use App\Services\MarketData\Persistence\EloquentCandleRepository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$basePath = dirname(__DIR__, 2);

// Explicitly isolate this worker from the normal development database.
$environment = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'pgsql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '5433',
    'DB_DATABASE' => 'marketsense_test',
    'DB_USERNAME' => 'marketsense',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
];

foreach ($environment as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

try {
    require $basePath . '/vendor/autoload.php';

    $app = require $basePath . '/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (DB::connection()->getDatabaseName() !== 'marketsense_test') {
        throw new RuntimeException(
            'Worker connected to an unexpected database.'
        );
    }

    $instrumentId = (int) ($argv[1] ?? 0);
    $timestamp = (int) ($argv[2] ?? 0);
    $readyFile = $argv[3] ?? '';
    $goFile = $argv[4] ?? '';

    if ($instrumentId <= 0 || $timestamp <= 0 || $readyFile === '' || $goFile === '') {
        throw new InvalidArgumentException('Invalid worker arguments.');
    }

    // Tell the parent process that this worker is ready.
    file_put_contents($readyFile, 'ready');

    // Wait until both workers are ready before starting.
    $deadline = microtime(true) + 20;

    while (!file_exists($goFile)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Worker start signal timed out.');
        }

        usleep(10000);
    }

    $candle = new NormalizedCandle(
        providerCode: 'test_provider',
        providerSymbol: 'TEST.US',
        timeframe: '1D',
        timestamp: new DateTimeImmutable('@' . $timestamp),
        open: '100.00',
        high: '110.00',
        low: '90.00',
        close: '105.00',
        volume: '1000',
        isComplete: false,
        sourcePayload: ['worker' => true],
    );

    $result = app(EloquentCandleRepository::class)->persist(
        $instrumentId,
        $candle
    );

    echo json_encode([
        'database' => DB::connection()->getDatabaseName(),
        'status' => $result,
    ], JSON_THROW_ON_ERROR);

} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage());
    exit(1);
}
