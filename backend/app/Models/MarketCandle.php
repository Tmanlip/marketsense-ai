<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketCandle extends Model
{
    use HasFactory;

    protected $fillable = [
        'instrument_id',
        'timeframe',
        'timestamp',
        'open',
        'high',
        'low',
        'close',
        'volume',
        'is_complete',
        'source_payload',
    ];

    protected function casts(): array
    {
        return [
            'timestamp' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'open' => 'decimal:10',
            'high' => 'decimal:10',
            'low' => 'decimal:10',
            'close' => 'decimal:10',
            'volume' => 'decimal:10',
            'is_complete' => 'boolean',
            'source_payload' => 'array',
        ];
    }

    /**
     * Get the instrument associated with this candle.
     */
    public function marketInstrument(): BelongsTo
    {
        return $this->belongsTo(
            MarketInstrument::class,
            'instrument_id'
        );
    }
}
