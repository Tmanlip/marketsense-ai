<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandleIngestionRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'instrument_id',
        'timeframe',
        'status',
        'started_at',
        'completed_at',
        'requested_from',
        'requested_to',
        'received_count',
        'processed_count',
        'inserted_count',
        'updated_count',
        'skipped_count',
        'rejected_count',
        'error_code',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'requested_from' => 'immutable_datetime',
            'requested_to' => 'immutable_datetime',
            'received_count' => 'integer',
            'processed_count' => 'integer',
            'inserted_count' => 'integer',
            'updated_count' => 'integer',
            'skipped_count' => 'integer',
            'rejected_count' => 'integer',
        ];
    }

    /**
     * Get the instrument associated with this ingestion run.
     */
    public function marketInstrument(): BelongsTo
    {
        return $this->belongsTo(
            MarketInstrument::class,
            'instrument_id'
        );
    }
}
