<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'operation_id',
    'inventory_transfer_id',
    'inventory_transfer_item_id',
    'quantity',
    'notes',
    'inventory_movement_id',
    'received_by',
    'created_at',
])]
class InventoryTransferReceipt extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Inventory transfer receipts are immutable and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Inventory transfer receipts are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operation_id' => 'integer',
            'inventory_transfer_id' => 'integer',
            'inventory_transfer_item_id' => 'integer',
            'quantity' => 'decimal:3',
            'inventory_movement_id' => 'integer',
            'received_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(InventoryTransferOperation::class, 'operation_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'inventory_transfer_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryTransferItem::class, 'inventory_transfer_item_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'inventory_movement_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
