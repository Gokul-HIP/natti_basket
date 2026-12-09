<?php

namespace App\Models;

use App\Support\QuantityScale;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'inventory_transfer_id',
    'product_id',
    'requested_quantity',
    'dispatched_quantity',
    'received_quantity',
    'returned_quantity',
    'lost_quantity',
    'damaged_quantity',
    'discrepancy_reason',
])]
class InventoryTransferItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inventory_transfer_id' => 'integer',
            'product_id' => 'integer',
            'requested_quantity' => 'decimal:3',
            'dispatched_quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'returned_quantity' => 'decimal:3',
            'lost_quantity' => 'decimal:3',
            'damaged_quantity' => 'decimal:3',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'inventory_transfer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(InventoryTransferReceipt::class, 'inventory_transfer_item_id')->orderByDesc('id');
    }

    public function reconciliations(): HasMany
    {
        return $this->hasMany(InventoryTransferReconciliation::class, 'inventory_transfer_item_id')->orderByDesc('id');
    }

    public function dispatchedMilli(): int
    {
        return QuantityScale::fromDb($this->dispatched_quantity);
    }

    public function receivedMilli(): int
    {
        return QuantityScale::fromDb($this->received_quantity);
    }

    public function returnedMilli(): int
    {
        return QuantityScale::fromDb($this->returned_quantity);
    }

    public function lostMilli(): int
    {
        return QuantityScale::fromDb($this->lost_quantity);
    }

    public function damagedMilli(): int
    {
        return QuantityScale::fromDb($this->damaged_quantity);
    }

    public function unresolvedInTransitMilli(): int
    {
        return max(
            0,
            $this->dispatchedMilli() - ($this->receivedMilli() + $this->returnedMilli() + $this->lostMilli() + $this->damagedMilli()),
        );
    }

    public function unresolvedInTransitQuantity(): string
    {
        return QuantityScale::toDbString($this->unresolvedInTransitMilli());
    }
}
