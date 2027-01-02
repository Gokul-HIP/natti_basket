<?php

namespace App\Models;

use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionDelivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'subscription_id',
        'seq',
        'delivery_date',
        'updated_date',
        'extension_for_delivery_id',
        'status',
        'delivery_slot_id',
        'local_store_id',
        'delivery_partner_id',
        'order_id',
        'generation_status',
        'generation_error',
        'delivered_at',
        'delivered_by_user_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'delivery_date' => 'immutable_date',
            'updated_date' => 'immutable_date',
            'extension_for_delivery_id' => 'integer',
            'status' => SubscriptionDeliveryStatus::class,
            'order_id' => 'integer',
            'generation_status' => SubscriptionDeliveryGenerationStatus::class,
            'delivered_at' => 'immutable_datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(SubscriptionSlot::class, 'delivery_slot_id');
    }

    public function localStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class);
    }

    public function deliveryPartner(): BelongsTo
    {
        return $this->belongsTo(DeliveryPartner::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by_user_id');
    }

    public function extensionForDelivery(): BelongsTo
    {
        return $this->belongsTo(self::class, 'extension_for_delivery_id');
    }
}
