<?php

namespace App\Models;

use App\Enums\SubscriptionPackResultStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPackResult extends Model
{
    protected $fillable = [
        'pack_id',
        'subscription_id',
        'status',
        'reason',
        'missing_items',
        'is_partial',
        'order_id',
        'attempts',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionPackResultStatus::class,
            'missing_items' => 'array',
            'is_partial' => 'boolean',
            'attempts' => 'integer',
        ];
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPack::class, 'pack_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
