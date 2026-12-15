<?php

namespace App\Models;

use Database\Factories\WeeklyBasketItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyBasketItem extends Model
{
    /** @use HasFactory<WeeklyBasketItemFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'weekly_basket_id',
        'product_id',
        'product_package_id',
        'quantity',
        'display_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekly_basket_id' => 'integer',
            'product_id' => 'integer',
            'product_package_id' => 'integer',
            'quantity' => 'integer',
            'display_order' => 'integer',
        ];
    }

    public function basket(): BelongsTo
    {
        return $this->belongsTo(WeeklyBasket::class, 'weekly_basket_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductPackage::class, 'product_package_id');
    }
}
