<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'display_name',
    'threshold_paise',
    'product_id',
    'product_package_id',
    'is_active',
    'display_order',
    'created_by',
    'updated_by',
])]
class CartGiftRule extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'threshold_paise' => 'integer',
            'product_id' => 'integer',
            'product_package_id' => 'integer',
            'is_active' => 'boolean',
            'display_order' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductPackage::class, 'product_package_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(CartGiftClaim::class, 'cart_gift_rule_id');
    }

    public function customerFacingName(): string
    {
        return filled($this->display_name) ? (string) $this->display_name : (string) $this->name;
    }
}
