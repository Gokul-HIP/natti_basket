<?php

namespace App\Models;

use App\Enums\CartGiftClaimStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'cart_id',
    'cart_gift_rule_id',
    'product_id',
    'product_package_id',
    'threshold_paise_snapshot',
    'status',
    'committed_order_id',
])]
class CartGiftClaim extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cart_id' => 'integer',
            'cart_gift_rule_id' => 'integer',
            'product_id' => 'integer',
            'product_package_id' => 'integer',
            'threshold_paise_snapshot' => 'integer',
            'status' => CartGiftClaimStatus::class,
            'committed_order_id' => 'integer',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(CartGiftRule::class, 'cart_gift_rule_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductPackage::class, 'product_package_id');
    }

    public function committedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'committed_order_id');
    }

    public function isCommitted(): bool
    {
        return $this->committed_order_id !== null;
    }
}
