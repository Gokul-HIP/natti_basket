<?php

namespace App\Models;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderPayment extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'payment_reference',
        'order_id',
        'payment_method',
        'gateway',
        'is_sandbox',
        'status',
        'expected_amount_paise',
        'captured_amount_paise',
        'gateway_order_id',
        'gateway_payment_id',
        'idempotency_key',
        'payload_hash',
        'failure_reason',
        'reconciliation_notes',
        'paid_at',
        'reconciled_at',
        'reconciled_by',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_method' => OrderPaymentMethod::class,
            'is_sandbox' => 'boolean',
            'status' => OrderPaymentRecordStatus::class,
            'expected_amount_paise' => 'integer',
            'captured_amount_paise' => 'integer',
            'paid_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    public static function formatGatewayLabel(?string $gateway): string
    {
        $normalized = trim((string) $gateway);

        return match (strtolower($normalized)) {
            'razorpay' => 'Razorpay',
            'sandbox' => 'Sandbox',
            '' => 'Unknown',
            default => ucfirst($normalized),
        };
    }

    public function gatewayLabel(): string
    {
        return self::formatGatewayLabel($this->gateway);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderPaymentEvent::class)->orderByDesc('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class)->orderByDesc('id');
    }

    public function reconciledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
