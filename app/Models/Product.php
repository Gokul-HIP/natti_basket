<?php

namespace App\Models;

use App\Enums\NutritionServingBasis;
use App\Enums\ProductCashbackType;
use App\Enums\ProductVerificationStatus;
use App\Enums\RecipeStatus;
use App\Enums\UnitOfMeasure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

#[Fillable([
    'category_id',
    'sku',
    'name',
    'name_kn',
    'slug',
    'short_description',
    'description',
    'shelf_life',
    'unit_quantity',
    'unit_of_measure',
    'selling_price_paise',
    'actual_price_paise',
    'cashback_type',
    'cashback_value',
    'is_active',
    'is_featured',
    'nutrition_serving_basis',
    'nutrition_source_note',
    'nutrition_approved',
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
            'cashback_type' => ProductCashbackType::class,
            'cashback_value' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'nutrition_serving_basis' => NutritionServingBasis::class,
            'nutrition_approved' => 'boolean',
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

    public function highlights(): HasMany
    {
        return $this->hasMany(ProductHighlight::class, 'product_id')
            ->orderBy('display_order')
            ->orderBy('id');
    }

    public function activeHighlights(): HasMany
    {
        return $this->highlights()->where('is_active', true);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(ProductPackage::class, 'product_id')
            ->orderBy('display_order')
            ->orderBy('id');
    }

    public function defaultPackage(): HasOne
    {
        return $this->hasOne(ProductPackage::class, 'product_id')
            ->where('is_default', true);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class, 'product_id');
    }

    public function nutritionFacts(): HasMany
    {
        return $this->hasMany(ProductNutritionFact::class, 'product_id')
            ->orderBy('id');
    }

    /**
     * Customer-facing nutrition facts are exposed ONLY when product-level nutrition_approved is true
     * and at least one nutrition fact exists.
     *
     * @return Collection<int, ProductNutritionFact>
     */
    public function approvedNutritionFacts(): Collection
    {
        if (! $this->nutrition_approved) {
            return collect();
        }

        $facts = $this->relationLoaded('nutritionFacts')
            ? $this->nutritionFacts
            : $this->nutritionFacts()->get();

        return $facts->isNotEmpty() ? $facts : collect();
    }

    public function hasApprovedNutrition(): bool
    {
        return $this->approvedNutritionFacts()->isNotEmpty();
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ProductVerification::class, 'product_id')
            ->orderByDesc('is_current')
            ->orderByDesc('id');
    }

    public function currentVerification(): HasOne
    {
        return $this->hasOne(ProductVerification::class, 'product_id')
            ->where('is_current', true)
            ->latest('id');
    }

    public function qualifiedAgronomistVerification(): ?ProductVerification
    {
        $verification = $this->currentVerification()->with('agronomist')->first();
        if (
            $verification === null
            || $verification->status !== ProductVerificationStatus::ApprovedByAdmin
            || ! ($verification->agronomist?->is_active ?? false)
        ) {
            return null;
        }

        return $verification;
    }

    public function recipes(): BelongsToMany
    {
        return $this->belongsToMany(Recipe::class, 'product_recipe')
            ->withPivot(['display_order'])
            ->withTimestamps()
            ->orderBy('product_recipe.display_order')
            ->orderBy('recipes.title');
    }

    public function publishedRecipes(): BelongsToMany
    {
        return $this->recipes()->where('recipes.status', RecipeStatus::Published->value);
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
