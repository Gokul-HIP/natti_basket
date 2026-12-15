<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderPaymentEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_payment_id',
        'razorpay_payment_id',
        'event_type',
        'from_status',
        'to_status',
        'gateway_event_id',
        'processing_status',
        'raw_payload',
        'notes',
        'actor_user_id',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_payload' => 'array',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (OrderPaymentEvent $event): void {
            // Allow limited webhook processing-status updates; all other mutations stay immutable.
            $allowed = ['processing_status', 'processed_at', 'notes'];
            $dirty = array_keys($event->getDirty());
            $forbidden = array_diff($dirty, $allowed);

            if ($forbidden !== []) {
                throw new LogicException('Order payment event records are immutable except processing fields.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Order payment event records cannot be deleted.');
        });
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class, 'order_payment_id');
    }

    public function razorpayPayment(): BelongsTo
    {
        return $this->belongsTo(RazorpayPayment::class, 'razorpay_payment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
