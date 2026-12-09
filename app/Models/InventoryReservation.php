<?php

namespace App\Models;

use App\Enums\InventoryReservationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'store_inventory_id',
    'local_store_id',
    'product_id',
    'quantity',
    'status',
    'reference_type',
    'reference_id',
    'reason',
    'reserved_by',
    'released_by',
    'released_at',
    'release_reason',
    'consumed_at',
])]
class InventoryReservation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'store_inventory_id' => 'integer',
            'local_store_id' => 'integer',
            'product_id' => 'integer',
            'quantity' => 'decimal:3',
            'status' => InventoryReservationStatus::class,
            'reference_id' => 'integer',
            'reserved_by' => 'integer',
            'released_by' => 'integer',
            'released_at' => 'datetime',
            'consumed_at' => 'datetime',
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

    public function reserver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
