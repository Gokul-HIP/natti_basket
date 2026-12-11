<?php

namespace App\Models;

use App\Enums\OrderRefundStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderRefund extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'refund_reference',
        'order_id',
        'order_payment_id',
        'status',
        'amount_paise',
        'reason',
        'trigger_type',
        'gateway',
        'is_sandbox',
        'gateway_refund_id',
        'idempotency_key',
        'payload_hash',
        'requested_by',
        'approved_by',
        'approved_at',
        'processed_at',
        'failure_reason',
        'retry_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderRefundStatus::class,
            'amount_paise' => 'integer',
            'is_sandbox' => 'boolean',
            'approved_at' => 'datetime',
            'processed_at' => 'datetime',
            'retry_count' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class, 'order_payment_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderRefundEvent::class)->orderByDesc('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OrderRefundAllocation::class)->orderBy('id');
    }

    public function requestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
