<?php

namespace App\Models;

use App\Enums\CouponApplicationMode;
use App\Enums\CouponCooldownUnit;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'title',
        'description',
        'application_mode',
        'discount_type',
        'discount_value_paise',
        'discount_rate_bps',
        'max_discount_paise',
        'alternative_discount_bps',
        'minimum_order_value_paise',
        'eligibility_scope',
        'global_redemption_limit',
        'per_customer_limit',
        'daily_per_customer_limit',
        'cooldown_enabled',
        'cooldown_value',
        'cooldown_unit',
        'starts_at',
        'ends_at',
        'is_active',
        'priority',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'application_mode' => CouponApplicationMode::class,
            'discount_type' => CouponDiscountType::class,
            'eligibility_scope' => CouponEligibilityScope::class,
            'discount_value_paise' => 'integer',
            'discount_rate_bps' => 'integer',
            'max_discount_paise' => 'integer',
            'alternative_discount_bps' => 'integer',
            'minimum_order_value_paise' => 'integer',
            'global_redemption_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'daily_per_customer_limit' => 'integer',
            'cooldown_enabled' => 'boolean',
            'cooldown_value' => 'integer',
            'cooldown_unit' => CouponCooldownUnit::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'priority' => 'integer',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'coupon_product_eligibilities')->withTimestamps();
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'coupon_category_eligibilities')->withTimestamps();
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isWindowOpen(?\DateTimeInterface $now = null): bool
    {
        $now = $now ?? now();

        if ($this->starts_at !== null && $this->starts_at > $now) {
            return false;
        }

        if ($this->ends_at !== null && $now >= $this->ends_at) {
            return false;
        }

        return true;
    }
}
