<?php

namespace App\Models;

use App\Enums\OrderReturnOperationType;
use App\Enums\OrderReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class OrderReturnOperation extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_return_id',
        'order_id',
        'operation_type',
        'idempotency_key',
        'payload_hash',
        'resulting_status',
        'notes',
        'actor_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operation_type' => OrderReturnOperationType::class,
            'resulting_status' => OrderReturnStatus::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Order return operation records are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Order return operation records cannot be deleted.');
        });
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(OrderReturnReceiptLine::class);
    }

    public function inspectionLines(): HasMany
    {
        return $this->hasMany(OrderReturnInspectionLine::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
