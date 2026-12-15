<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('marketsense:moomoo-enrich-approved {--apply}', function () {
    $approvedInstrumentIds = [4, 156, 158, 169];
    $apply = (bool) $this->option('apply');
    $dryRun = !$apply;

    $this->comment(
        $dryRun
            ? 'Moomoo approved instrument enrichment: DRY-RUN'
            : 'Moomoo approved instrument enrichment: APPLY'
    );

    $service = app(
        \App\Services\MarketData\Providers\Moomoo\MoomooInstrumentEnrichmentService::class
    );
    $report = $service->enrich($approvedInstrumentIds, $dryRun);

    foreach ($report['results'] as $result) {
        $details = [];

        foreach (['reason', 'instrument_type', 'provider_symbol', 'security_type', 'exact_match_count'] as $key) {
            if (array_key_exists($key, $result)) {
                $details[] = $key.'='.$result[$key];
            }
        }

        $suffix = $details === [] ? '' : ' '.implode(' ', $details);
        $this->line('instrument_id='.$result['instrument_id'].' status='.$result['status'].$suffix);
    }

    $summaryParts = [];
    foreach ($report['summary'] as $status => $count) {
        $summaryParts[] = $status.'='.$count;
    }

    $this->comment('Summary: '.implode(' ', $summaryParts));

    return $report['summary']['persistence_conflict'] > 0 ? 1 : 0;
})->purpose('Dry-run or apply enrichment for approved Moomoo instruments');
