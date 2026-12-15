<?php

namespace App\Models;

use Database\Factories\WeeklyBasketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeeklyBasket extends Model
{
    /** @use HasFactory<WeeklyBasketFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
        'starts_at',
        'ends_at',
        'is_active',
        'display_order',
        'calculated_mrp_paise',
        'calculated_selling_paise',
        'mrp_paise',
        'selling_price_paise',
        'prices_manual',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'display_order' => 'integer',
            'calculated_mrp_paise' => 'integer',
            'calculated_selling_paise' => 'integer',
            'mrp_paise' => 'integer',
            'selling_price_paise' => 'integer',
            'prices_manual' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(WeeklyBasketItem::class)->orderBy('display_order')->orderBy('id');
    }

    public function cartLines(): HasMany
    {
        return $this->hasMany(CartWeeklyBasketLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isWindowOpen(?\DateTimeInterface $now = null): bool
    {
        $now = $now ?? now();

        return $this->is_active
            && $this->starts_at <= $now
            && $this->ends_at >= $now;
    }

    public function savingsPaise(): int
    {
        $mrp = (int) $this->mrp_paise;
        $sell = (int) $this->selling_price_paise;

        return $mrp > $sell ? $mrp - $sell : 0;
    }
}
