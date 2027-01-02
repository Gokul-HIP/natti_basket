<?php

namespace App\Models;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_code',
        'customer_profile_id',
        'customer_address_id',
        'service_area_id',
        'delivery_address_snapshot',
        'order_status',
        'payment_status',
        'reservation_status',
        'delivery_status',
        'assigned_store_id',
        'assigned_delivery_partner_id',
        'store_assignment_mode',
        'partner_assignment_mode',
        'subtotal_paise',
        'discount_paise',
        'deal_discount_paise',
        'main_coupon_discount_paise',
        'alternative_coupon_discount_paise',
        'coupon_discount_paise',
        'admin_adjustment_paise',
        'applied_coupon_id',
        'applied_coupon_code_snapshot',
        'entered_coupon_code_snapshot',
        'promotion_snapshot',
        'delivery_charge_paise',
        'payable_amount_paise',
        'wallet_paise',
        'currency',
        'scheduled_delivery_date',
        'delivery_slot',
        'delivery_instructions',
        'delivery_instructions_snapshot',
        'admin_notes',
        'source_channel',
        'is_subscription',
        'subscription_pack_id',
        'placement_idempotency_key',
        'placed_at',
        'confirmed_at',
        'packed_at',
        'ready_for_dispatch_at',
        'dispatched_at',
        'inventory_deducted_at',
        'delivered_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'created_by',
        'updated_by',
        'cancelled_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_address_snapshot' => 'array',
            'promotion_snapshot' => 'array',
            'delivery_instructions_snapshot' => 'array',
            'is_subscription' => 'boolean',
            'order_status' => OrderStatus::class,
            'payment_status' => OrderPaymentStatus::class,
            'reservation_status' => OrderReservationStatus::class,
            'delivery_status' => OrderDeliveryStatus::class,
            'subtotal_paise' => 'integer',
            'discount_paise' => 'integer',
            'deal_discount_paise' => 'integer',
            'main_coupon_discount_paise' => 'integer',
            'alternative_coupon_discount_paise' => 'integer',
            'coupon_discount_paise' => 'integer',
            'admin_adjustment_paise' => 'integer',
            'delivery_charge_paise' => 'integer',
            'payable_amount_paise' => 'integer',
            'wallet_paise' => 'integer',
            'scheduled_delivery_date' => 'date',
            'placed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'packed_at' => 'datetime',
            'ready_for_dispatch_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'inventory_deducted_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function subscriptionPack(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPack::class, 'subscription_pack_id');
    }

    public function scopeExcludeSubscription($query)
    {
        return $query->where('is_subscription', false);
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function customerAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class);
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function assignedStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'assigned_store_id');
    }

    public function assignedDeliveryPartner(): BelongsTo
    {
        return $this->belongsTo(DeliveryPartner::class, 'assigned_delivery_partner_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function appliedCoupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'applied_coupon_id');
    }

    public function adminAdjustments(): HasMany
    {
        return $this->hasMany(OrderAdminAdjustment::class);
    }

    public function couponRedemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function merchandiseNetPaise(): int
    {
        return max(0, (int) $this->subtotal_paise - (int) $this->discount_paise - (int) $this->admin_adjustment_paise);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderByDesc('id');
    }

    public function statusNotes(): HasMany
    {
        return $this->hasMany(OrderStatusNote::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->orderByDesc('id');
    }

    public function razorpayPayments(): HasMany
    {
        return $this->hasMany(RazorpayPayment::class)->orderByDesc('id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class)->orderByDesc('id');
    }

    public function reservationEvents(): HasMany
    {
        return $this->hasMany(InventoryReservationEvent::class)->orderByDesc('id');
    }

    public function assignmentHistories(): HasMany
    {
        return $this->hasMany(OrderAssignmentHistory::class)->orderByDesc('id');
    }

    public function deliveryHistories(): HasMany
    {
        return $this->hasMany(OrderDeliveryHistory::class)->orderByDesc('id');
    }

    public function orderReturn(): HasOne
    {
        return $this->hasOne(OrderReturn::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancellable(): bool
    {
        return $this->order_status?->isCancellable() === true
            && in_array($this->delivery_status, [
                OrderDeliveryStatus::Unassigned,
                OrderDeliveryStatus::StoreAssigned,
                OrderDeliveryStatus::PartnerAssigned,
            ], true)
            && $this->inventory_deducted_at === null;
    }
}
