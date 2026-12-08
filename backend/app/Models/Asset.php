<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use HasFactory;

    protected $fillable = [
        'symbol',
        'name',
        'asset_type',
        'base_currency',
    ];

    /**
     * Get all provider instruments associated with this asset.
     */
    public function marketInstruments(): HasMany
    {
        return $this->hasMany(MarketInstrument::class);
    }
}
