<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponCustomerDailyRedemption extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'coupon_id',
        'customer_profile_id',
        'bucket_date',
        'redeemed_count',
        'pending_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bucket_date' => 'date',
            'redeemed_count' => 'integer',
            'pending_count' => 'integer',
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
}
