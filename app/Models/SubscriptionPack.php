<?php

namespace App\Models;

use App\Enums\SubscriptionPackStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPack extends Model
{
    protected $fillable = [
        'delivery_date',
        'active_delivery_date',
        'name',
        'status',
        'note',
        'created_by',
        'published_at',
        'orders_created_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'delivery_date' => 'immutable_date',
            'active_delivery_date' => 'immutable_date',
            'status' => SubscriptionPackStatus::class,
            'published_at' => 'immutable_datetime',
            'orders_created_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionPackItem::class, 'pack_id')->orderBy('sort_order')->orderBy('id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(SubscriptionPackResult::class, 'pack_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'subscription_pack_id');
    }

    public function isLocked(): bool
    {
        return $this->orders()->exists()
            || $this->results()->where('status', 'created')->exists();
    }
}
