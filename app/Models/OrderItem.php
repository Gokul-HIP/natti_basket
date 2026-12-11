<?php

namespace App\Models;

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
        'product_id',
        'product_name_snapshot',
        'sku_code_snapshot',
        'unit_quantity_snapshot',
        'unit_of_measure_snapshot',
        'unit_price_paise',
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
        'quantity',
        'line_subtotal_paise',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_quantity_snapshot' => 'integer',
            'unit_price_paise' => 'integer',
            'regular_unit_price_paise' => 'integer',
            'deal_unit_price_paise' => 'integer',
            'deal_discount_paise' => 'integer',
            'main_coupon_discount_paise' => 'integer',
            'alternative_coupon_discount_paise' => 'integer',
            'admin_adjustment_paise' => 'integer',
            'net_line_paise' => 'integer',
            'refunded_merchandise_paise' => 'integer',
            'refunded_qty_milli' => 'integer',
            'quantity' => 'decimal:3',
            'line_subtotal_paise' => 'integer',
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
