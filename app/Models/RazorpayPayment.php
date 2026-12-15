<?php

namespace App\Models;

use App\Enums\RazorpayPaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RazorpayPayment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'order_payment_id',
        'attempt_no',
        'attempt_reference',
        'razorpay_order_id',
        'razorpay_payment_id',
        'amount_paise',
        'currency',
        'status',
        'is_winning_capture',
        'signature_verified_at',
        'webhook_verified_at',
        'captured_at',
        'failed_at',
        'failure_code',
        'failure_message',
        'refund_id',
        'refund_status',
        'refunded_amount_paise',
        'refunded_at',
        'idempotency_key',
        'gateway_response_snapshot',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'order_payment_id' => 'integer',
            'attempt_no' => 'integer',
            'amount_paise' => 'integer',
            'status' => RazorpayPaymentStatus::class,
            'is_winning_capture' => 'boolean',
            'signature_verified_at' => 'datetime',
            'webhook_verified_at' => 'datetime',
            'captured_at' => 'datetime',
            'failed_at' => 'datetime',
            'refunded_amount_paise' => 'integer',
            'refunded_at' => 'datetime',
            'gateway_response_snapshot' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class, 'order_payment_id');
    }

    public function paymentEvents(): HasMany
    {
        return $this->hasMany(OrderPaymentEvent::class, 'razorpay_payment_id');
    }
}
