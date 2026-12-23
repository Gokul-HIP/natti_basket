<?php

namespace App\Models;

use App\Enums\OrderItemLineType;
use App\Support\QuantityScale;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'line_type',
        'product_id',
        'product_package_id',
        'weekly_basket_id',
        'cart_gift_rule_id',
        'product_name_snapshot',
        'package_label_snapshot',
        'package_quantity_milli_snapshot',
        'sku_code_snapshot',
        'unit_quantity_snapshot',
        'unit_of_measure_snapshot',
        'unit_price_paise',
        'mrp_paise_snapshot',
        'selling_price_paise_snapshot',
        'regular_unit_price_paise',
        'deal_unit_price_paise',
        'deal_campaign_product_id',
        'deal_discount_paise',
        'main_coupon_discount_paise',
        'alternative_coupon_discount_paise',
        'admin_adjustment_paise',
        'net_line_paise',
        'refunded_merchandise_paise',
        'refunded_qty_milli',
        'cashback_paise',
        'cashback_reversed_paise',
        'quantity',
        'line_subtotal_paise',
        'components_snapshot',
        'source_cart_item_id',
        'source_cart_weekly_basket_line_id',
        'source_cart_gift_claim_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_type' => OrderItemLineType::class,
            'package_quantity_milli_snapshot' => 'integer',
            'unit_quantity_snapshot' => 'integer',
            'unit_price_paise' => 'integer',
            'mrp_paise_snapshot' => 'integer',
            'selling_price_paise_snapshot' => 'integer',
            'regular_unit_price_paise' => 'integer',
            'deal_unit_price_paise' => 'integer',
            'deal_discount_paise' => 'integer',
            'main_coupon_discount_paise' => 'integer',
            'alternative_coupon_discount_paise' => 'integer',
            'admin_adjustment_paise' => 'integer',
            'net_line_paise' => 'integer',
            'refunded_merchandise_paise' => 'integer',
            'refunded_qty_milli' => 'integer',
            'cashback_paise' => 'integer',
            'cashback_reversed_paise' => 'integer',
            'quantity' => 'decimal:3',
            'line_subtotal_paise' => 'integer',
            'components_snapshot' => 'array',
            'source_cart_item_id' => 'integer',
            'source_cart_weekly_basket_line_id' => 'integer',
            'source_cart_gift_claim_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductPackage::class, 'product_package_id');
    }

    public function weeklyBasket(): BelongsTo
    {
        return $this->belongsTo(WeeklyBasket::class, 'weekly_basket_id');
    }

    public function cartGiftRule(): BelongsTo
    {
        return $this->belongsTo(CartGiftRule::class, 'cart_gift_rule_id');
    }

    public function dealCampaignProduct(): BelongsTo
    {
        return $this->belongsTo(DealCampaignProduct::class);
    }

    public function merchandiseNetPaise(): int
    {
        $promoNet = $this->net_line_paise !== null
            ? (int) $this->net_line_paise
            : max(
                0,
                (int) $this->line_subtotal_paise
                - (int) $this->deal_discount_paise
                - (int) $this->main_coupon_discount_paise
                - (int) $this->alternative_coupon_discount_paise,
            );

        return max(0, $promoNet - (int) $this->admin_adjustment_paise);
    }

    public function refundableMerchandisePaise(): int
    {
        return max(0, $this->merchandiseNetPaise() - (int) $this->refunded_merchandise_paise);
    }

    public function orderedQtyMilli(): int
    {
        return QuantityScale::fromDb($this->quantity);
    }

    public function remainingRefundableQtyMilli(): int
    {
        return max(0, $this->orderedQtyMilli() - (int) $this->refunded_qty_milli);
    }
}
