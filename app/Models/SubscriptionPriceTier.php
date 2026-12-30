<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPriceTier extends Model
{
    protected $fillable = [
        'members',
        'price_paise',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'members' => 'integer',
            'price_paise' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
