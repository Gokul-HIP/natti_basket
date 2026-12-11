<?php

namespace App\Models;

use App\Enums\CouponRedemptionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponRedemption extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'coupon_id',
        'customer_profile_id',
        'order_id',
        'idempotency_key',
        'status',
        'eligible_subtotal_paise',
        'non_eligible_subtotal_paise',
        'main_discount_paise',
        'alternative_discount_paise',
        'total_discount_paise',
        'bucket_date',
        'reserved_at',
        'expires_at',
        'redeemed_at',
        'released_at',
        'restored_at',
        'release_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CouponRedemptionStatus::class,
            'eligible_subtotal_paise' => 'integer',
            'non_eligible_subtotal_paise' => 'integer',
            'main_discount_paise' => 'integer',
            'alternative_discount_paise' => 'integer',
            'total_discount_paise' => 'integer',
            'bucket_date' => 'date',
            'reserved_at' => 'datetime',
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'released_at' => 'datetime',
            'restored_at' => 'datetime',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
