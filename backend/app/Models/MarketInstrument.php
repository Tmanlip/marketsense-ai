<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketInstrument extends Model
{
    use HasFactory;

    protected $fillable = [
        'asset_id',
        'provider_id',
        'provider_symbol',
        'exchange',
        'instrument_type',
        'quote_currency',
        'active',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the underlying asset.
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * Get the data provider.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Get historical candles for this instrument.
     */
    public function marketCandles(): HasMany
    {
        return $this->hasMany(MarketCandle::class, 'instrument_id');
    }

    /**
     * Get candle ingestion history for this instrument.
     */
    public function candleIngestionRuns(): HasMany
    {
        return $this->hasMany(
            CandleIngestionRun::class,
            'instrument_id'
        );
    }
}
