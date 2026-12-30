<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionHoliday extends Model
{
    protected $fillable = [
        'date',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
        ];
    }
}
