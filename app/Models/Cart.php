<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
])]
class Cart extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderByDesc('updated_at')->orderByDesc('id');
    }

    public function giftClaims(): HasMany
    {
        return $this->hasMany(CartGiftClaim::class)->orderByDesc('updated_at')->orderByDesc('id');
    }

    public function weeklyBasketLines(): HasMany
    {
        return $this->hasMany(CartWeeklyBasketLine::class)->orderByDesc('updated_at')->orderByDesc('id');
    }
}
