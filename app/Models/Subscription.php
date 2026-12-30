<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'customer_name',
        'customer_phone',
        'customer_address_id',
        'address_snapshot',
        'members',
        'delivery_slot_id',
        'plan_days',
        'price_amount_paise',
        'delivery_charge_amount_paise',
        'total_amount_paise',
        'start_date',
        'end_date',
        'status',
        'live_user_id',
        'auto_renew',
        'payment_provider',
        'payment_reference',
        'payment_status',
        'paid_at',
        'first_delivered_at',
        'cancelled_at',
        'cancel_reason',
        'refund_required',
        'local_store_id',
        'delivery_partner_id',
        'assignment_mode',
        'renewed_from_id',
    ];

    protected function casts(): array
    {
        return [
            'address_snapshot' => 'array',
            'members' => 'integer',
            'plan_days' => 'integer',
            'price_amount_paise' => 'integer',
            'delivery_charge_amount_paise' => 'integer',
            'total_amount_paise' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'status' => SubscriptionStatus::class,
            'live_user_id' => 'integer',
            'auto_renew' => 'boolean',
            'paid_at' => 'immutable_datetime',
            'first_delivered_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'refund_required' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_address_id');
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

    public function deliveries(): HasMany
    {
        return $this->hasMany(SubscriptionDelivery::class);
    }

    public function pauses(): HasMany
    {
        return $this->hasMany(SubscriptionPause::class);
    }

    public function packResults(): HasMany
    {
        return $this->hasMany(SubscriptionPackResult::class, 'subscription_id');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }
}
