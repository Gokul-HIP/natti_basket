<?php

namespace App\Models;

use App\Enums\InventoryDispositionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'operation_id',
    'inventory_transfer_id',
    'inventory_transfer_item_id',
    'disposition_type',
    'quantity',
    'reason',
    'notes',
    'physical_return_confirmed',
    'inventory_movement_id',
    'reconciled_by',
    'created_at',
])]
class InventoryTransferReconciliation extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Inventory transfer reconciliations are immutable and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Inventory transfer reconciliations are immutable and cannot be deleted.');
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
            'disposition_type' => InventoryDispositionType::class,
            'quantity' => 'decimal:3',
            'physical_return_confirmed' => 'boolean',
            'inventory_movement_id' => 'integer',
            'reconciled_by' => 'integer',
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

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }
}
