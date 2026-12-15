<?php

namespace App\Models;

use Database\Factories\CartWeeklyBasketLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartWeeklyBasketLine extends Model
{
    /** @use HasFactory<CartWeeklyBasketLineFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cart_id',
        'weekly_basket_id',
        'quantity',
        'name_snapshot',
        'selling_price_paise_snapshot',
        'mrp_paise_snapshot',
        'components_snapshot',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cart_id' => 'integer',
            'weekly_basket_id' => 'integer',
            'quantity' => 'integer',
            'selling_price_paise_snapshot' => 'integer',
            'mrp_paise_snapshot' => 'integer',
            'components_snapshot' => 'array',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function basket(): BelongsTo
    {
        return $this->belongsTo(WeeklyBasket::class, 'weekly_basket_id');
    }
}
