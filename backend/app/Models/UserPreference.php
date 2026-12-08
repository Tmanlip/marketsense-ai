<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'base_currency',
        'timezone',
        'risk_profile',
        'default_horizon',
        'notification_settings',
    ];

    protected function casts(): array
    {
        return [
            'notification_settings' => 'array',
        ];
    }

    /**
     * Get the user who owns these preferences.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
