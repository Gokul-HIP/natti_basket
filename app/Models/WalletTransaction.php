<?php

namespace App\Models;

use App\Enums\WalletTransactionSource;
use App\Enums\WalletTransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable ledger row. Corrections are new rows, never updates or deletes.
 */
#[Fillable([
    'wallet_id',
    'type',
    'amount_paise',
    'balance_after_paise',
    'source',
    'order_id',
    'order_refund_id',
    'idempotency_key',
    'note',
    'created_by',
])]
class WalletTransaction extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wallet_id' => 'integer',
            'type' => WalletTransactionType::class,
            'amount_paise' => 'integer',
            'balance_after_paise' => 'integer',
            'source' => WalletTransactionSource::class,
            'order_id' => 'integer',
            'order_refund_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Wallet transactions are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Wallet transactions cannot be deleted.');
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(OrderRefund::class, 'order_refund_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCredit(): bool
    {
        return $this->type === WalletTransactionType::Credit;
    }

    /**
     * The ledger label for admins. A referral debit is a taken-back reward, not a reward.
     */
    public function sourceLabel(): string
    {
        if ($this->source === WalletTransactionSource::Referral && ! $this->isCredit()) {
            return 'Referral reversal';
        }

        return $this->source->label();
    }

    /**
     * The label a customer sees; see {@see WalletTransactionSource::customerLabel()}.
     */
    public function customerSourceLabel(bool $cashbackVisible): string
    {
        if ($this->source === WalletTransactionSource::Referral) {
            return $this->sourceLabel();
        }

        return $this->source->customerLabel($cashbackVisible);
    }

    /**
     * Whether the customer's wallet list shows the reason line under this row: always for referral rows (they are
     * not cashback), and for cashback reversals only while cashback is visible.
     */
    public function showsCustomerReason(bool $cashbackVisible): bool
    {
        return $this->source === WalletTransactionSource::Referral
            || ($cashbackVisible && $this->source === WalletTransactionSource::Reversal);
    }

    /**
     * The reason shown next to the row. Cashback reversals written before readable reasons existed carry a refund
     * reference instead, so they get a plain fallback sentence.
     */
    public function displayNote(): ?string
    {
        $note = filled($this->note) ? (string) $this->note : null;

        if ($this->source !== WalletTransactionSource::Reversal) {
            return $note;
        }

        if ($note !== null && str_starts_with($note, 'Cashback ') && str_contains($note, ' — ')) {
            return $note;
        }

        $order = $this->relationLoaded('order') ? $this->order : $this->order()->first(['id', 'order_code']);

        return $order !== null
            ? "Cashback reversed — order {$order->order_code} was refunded"
            : 'Cashback reversed — the order was refunded';
    }
}
