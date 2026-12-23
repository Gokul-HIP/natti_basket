<?php

namespace App\Models;

use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use Database\Factories\CheckoutPaymentAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckoutPaymentAttempt extends Model
{
    /** @use HasFactory<CheckoutPaymentAttemptFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'public_reference',
        'customer_profile_id',
        'cart_id',
        'customer_address_id',
        'scheduled_delivery_date',
        'delivery_slot',
        'delivery_instructions',
        'payment_method',
        'entered_coupon_code',
        'cart_fingerprint',
        'pricing_snapshot',
        'checkout_snapshot',
        'razorpay_order_id',
        'razorpay_payment_id',
        'amount_paise',
        'wallet_paise',
        'currency',
        'status',
        'idempotency_key',
        'signature_verified_at',
        'webhook_verified_at',
        'failed_at',
        'failure_code',
        'failure_message',
        'gateway_response_snapshot',
        'order_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_profile_id' => 'integer',
            'cart_id' => 'integer',
            'customer_address_id' => 'integer',
            'scheduled_delivery_date' => 'date',
            'delivery_slot' => DeliverySlot::class,
            'payment_method' => OrderPaymentMethod::class,
            'pricing_snapshot' => 'array',
            'checkout_snapshot' => 'array',
            'amount_paise' => 'integer',
            'wallet_paise' => 'integer',
            'status' => CheckoutPaymentAttemptStatus::class,
            'signature_verified_at' => 'datetime',
            'webhook_verified_at' => 'datetime',
            'failed_at' => 'datetime',
            'gateway_response_snapshot' => 'array',
            'order_id' => 'integer',
        ];
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function customerAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
