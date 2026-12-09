<?php

namespace App\Models;

use App\Enums\UnitOfMeasure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'category_id',
    'sku',
    'name',
    'name_kn',
    'slug',
    'short_description',
    'description',
    'unit_quantity',
    'unit_of_measure',
    'selling_price_paise',
    'actual_price_paise',
    'is_active',
    'is_featured',
    'created_by',
    'updated_by',
])]
class Product extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'unit_quantity' => 'decimal:3',
            'unit_of_measure' => UnitOfMeasure::class,
            'selling_price_paise' => 'integer',
            'actual_price_paise' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id')
            ->orderByDesc('is_primary')
            ->orderBy('display_order')
            ->orderBy('id');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class, 'product_id')
            ->where('is_primary', true);
    }

    public function storeInventories(): HasMany
    {
        return $this->hasMany(StoreInventory::class, 'product_id');
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'product_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('products.is_active', true);
    }

    public function scopePublishable(Builder $query): Builder
    {
        return $query
            ->where('products.is_active', true)
            ->whereHas('category', static fn (Builder $cat): Builder => $cat->where('categories.is_active', true));
    }

    public function discountPaise(): int
    {
        return max(0, $this->actual_price_paise - $this->selling_price_paise);
    }

    public function discountPercentage(): int
    {
        if ($this->actual_price_paise <= 0) {
            return 0;
        }

        return (int) round(($this->discountPaise() / $this->actual_price_paise) * 100);
    }
}
