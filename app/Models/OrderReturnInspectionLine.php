<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderReturnInspectionLine extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_return_operation_id',
        'order_return_id',
        'order_id',
        'order_return_item_id',
        'order_item_id',
        'operation_type',
        'sellable_quantity',
        'damaged_quantity',
        'inventory_movement_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sellable_quantity' => 'decimal:3',
            'damaged_quantity' => 'decimal:3',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Order return inspection line records are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Order return inspection line records cannot be deleted.');
        });
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(OrderReturnOperation::class, 'order_return_operation_id');
    }

    public function returnItem(): BelongsTo
    {
        return $this->belongsTo(OrderReturnItem::class, 'order_return_item_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function inventoryMovement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class);
    }
}
