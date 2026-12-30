<?php

namespace App\Models;

use App\Enums\SubscriptionPauseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPause extends Model
{
    protected $fillable = [
        'subscription_id',
        'from_date',
        'to_date',
        'days',
        'status',
        'requested_by',
        'channel',
        'note',
        'requested_by_user_id',
        'cancelled_at',
        'cancelled_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => 'immutable_date',
            'to_date' => 'immutable_date',
            'days' => 'integer',
            'status' => SubscriptionPauseStatus::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function requestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
