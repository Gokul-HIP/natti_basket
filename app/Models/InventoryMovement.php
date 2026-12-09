<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'store_inventory_id',
    'local_store_id',
    'product_id',
    'movement_type',
    'quantity_delta',
    'balance_before',
    'balance_after',
    'reason',
    'reference_type',
    'reference_id',
    'created_by',
    'created_at',
])]
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Inventory movements are immutable and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Inventory movements are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'store_inventory_id' => 'integer',
            'local_store_id' => 'integer',
            'product_id' => 'integer',
            'movement_type' => InventoryMovementType::class,
            'quantity_delta' => 'decimal:3',
            'balance_before' => 'decimal:3',
            'balance_after' => 'decimal:3',
            'reference_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function storeInventory(): BelongsTo
    {
        return $this->belongsTo(StoreInventory::class, 'store_inventory_id');
    }

    public function localStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'local_store_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
