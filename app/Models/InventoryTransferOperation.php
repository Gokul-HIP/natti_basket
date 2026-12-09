<?php

namespace App\Models;

use App\Enums\InventoryOperationType;
use App\Enums\InventoryTransferStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'inventory_transfer_id',
    'operation_type',
    'idempotency_key',
    'payload_hash',
    'resulting_status',
    'notes',
    'created_by',
    'created_at',
])]
class InventoryTransferOperation extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Inventory transfer operations are immutable and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Inventory transfer operations are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inventory_transfer_id' => 'integer',
            'operation_type' => InventoryOperationType::class,
            'resulting_status' => InventoryTransferStatus::class,
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'inventory_transfer_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(InventoryTransferReceipt::class, 'operation_id');
    }

    public function reconciliations(): HasMany
    {
        return $this->hasMany(InventoryTransferReconciliation::class, 'operation_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
