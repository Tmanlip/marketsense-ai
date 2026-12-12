<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstrumentDiscoveryRun extends Model
{
    protected $fillable = [
        'user_id',
        'provider_code',
        'category',
        'market',
        'filters',
        'status',
        'total_count',
        'persisted_count',
        'error_code',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'total_count' => 'integer',
            'persisted_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
