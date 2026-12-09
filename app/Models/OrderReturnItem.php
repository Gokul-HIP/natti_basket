<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturnItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_return_id',
        'order_id',
        'order_item_id',
        'dispatched_quantity',
        'cumulative_received_quantity',
        'cumulative_sellable_quantity',
        'cumulative_damaged_quantity',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dispatched_quantity' => 'decimal:3',
            'cumulative_received_quantity' => 'decimal:3',
            'cumulative_sellable_quantity' => 'decimal:3',
            'cumulative_damaged_quantity' => 'decimal:3',
        ];
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(OrderReturnReceiptLine::class)->orderByDesc('id');
    }

    public function inspectionLines(): HasMany
    {
        return $this->hasMany(OrderReturnInspectionLine::class)->orderByDesc('id');
    }
}
