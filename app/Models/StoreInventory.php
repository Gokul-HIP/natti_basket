<?php

namespace App\Models;

use App\Enums\AdminRole;
use App\Support\QuantityScale;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'local_store_id',
    'product_id',
    'quantity_on_hand',
    'reserved_quantity',
    'low_stock_threshold',
    'is_active',
    'last_movement_at',
    'created_by',
    'updated_by',
])]
class StoreInventory extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'local_store_id' => 'integer',
            'product_id' => 'integer',
            'quantity_on_hand' => 'decimal:3',
            'reserved_quantity' => 'decimal:3',
            'low_stock_threshold' => 'decimal:3',
            'is_active' => 'boolean',
            'last_movement_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function localStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'local_store_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'store_inventory_id')->orderByDesc('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class, 'store_inventory_id')->orderByDesc('id');
    }

    public function onHandMilli(): int
    {
        return QuantityScale::fromDb($this->quantity_on_hand);
    }

    public function reservedMilli(): int
    {
        return QuantityScale::fromDb($this->reserved_quantity);
    }

    public function availableMilli(): int
    {
        return max(0, $this->onHandMilli() - $this->reservedMilli());
    }

    public function availableQuantity(): string
    {
        return QuantityScale::toDbString($this->availableMilli());
    }

    public function thresholdMilli(): ?int
    {
        return $this->low_stock_threshold !== null ? QuantityScale::fromDb($this->low_stock_threshold) : null;
    }

    public function isOutOfStock(): bool
    {
        return $this->availableMilli() <= 0;
    }

    public function isLowStock(): bool
    {
        $threshold = $this->thresholdMilli();
        $available = $this->availableMilli();

        return $threshold !== null && $available > 0 && $available <= $threshold;
    }

    public function stockStatusLabel(): string
    {
        if ($this->isOutOfStock()) {
            return 'Out of Stock';
        }

        if ($this->isLowStock()) {
            return 'Low Stock';
        }

        return 'In Stock';
    }

    public function stockStatusBadgeVariant(): string
    {
        if ($this->isOutOfStock()) {
            return 'danger';
        }

        if ($this->isLowStock()) {
            return 'warning';
        }

        return 'ready';
    }

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.view')) {
            return $query->whereRaw('1 = 0');
        }

        if ($actor->isSuperAdmin() || $actor->hasAnyRole([AdminRole::Admin->value, AdminRole::OrderManager->value])) {
            return $query;
        }

        if ($actor->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null
                ? $query->where('store_inventories.local_store_id', $assignedStoreId)
                : $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('1 = 0');
    }

    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->whereRaw('(quantity_on_hand - reserved_quantity) <= 0');
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereNotNull('low_stock_threshold')
            ->whereRaw('(quantity_on_hand - reserved_quantity) > 0')
            ->whereRaw('(quantity_on_hand - reserved_quantity) <= low_stock_threshold');
    }
}
