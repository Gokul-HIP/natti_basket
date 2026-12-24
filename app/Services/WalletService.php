<?php

namespace App\Services;

use App\Enums\WalletTransactionSource;
use App\Enums\WalletTransactionType;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The only writer of wallets and wallet_transactions. Every change runs in a database transaction under a row
 * lock on the wallet, is idempotent by key (the same key is a no-op that returns the original row), and can
 * never take the balance below zero. The ledger is append-only: corrections are new rows.
 */
class WalletService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * The customer's wallet, created lazily on first use (also for accounts created from WhatsApp).
     */
    public function walletFor(User $user): Wallet
    {
        $existing = Wallet::query()->where('user_id', $user->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return Wallet::query()->create(['user_id' => $user->id, 'balance_paise' => 0]);
        } catch (UniqueConstraintViolationException) {
            return Wallet::query()->where('user_id', $user->id)->firstOrFail();
        }
    }

    /**
     * Current balance without creating a wallet for customers who never used one.
     */
    public function balancePaise(User $user): int
    {
        return (int) Wallet::query()->where('user_id', $user->id)->value('balance_paise');
    }

    /**
     * Consistent money formatting: whole rupees when no paise ("₹130"), two decimals when paise exist ("₹130.50").
     */
    public static function formatPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $abs = abs($paise);
        $rupees = intdiv($abs, 100);
        $rem = $abs % 100;

        if ($rem === 0) {
            return $sign.'₹'.number_format($rupees, 0);
        }

        return $sign.'₹'.number_format($rupees, 0).'.'.str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{
     *     filter: string,
     *     transactions: Collection<int, WalletTransaction>,
     *     has_more: bool,
     *     has_any_transactions: bool,
     *     stats: array{cashback_earned_paise: int, referral_earned_paise: int, used_on_orders_paise: int}
     * }
     */
    public function customerLedgerViewData(User $user, string $filter = 'all', int $limit = 15): array
    {
        $normalizedFilter = in_array($filter, ['all', 'earned', 'spent', 'refunds'], true) ? $filter : 'all';
        $safeLimit = max(1, $limit);
        $walletId = Wallet::query()->where('user_id', $user->id)->value('id');

        if ($walletId === null) {
            return [
                'filter' => $normalizedFilter,
                'transactions' => collect(),
                'has_more' => false,
                'has_any_transactions' => false,
                'stats' => [
                    'cashback_earned_paise' => 0,
                    'referral_earned_paise' => 0,
                    'used_on_orders_paise' => 0,
                ],
            ];
        }

        $agg = WalletTransaction::query()
            ->where('wallet_id', $walletId)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN source = ? AND type = ? THEN amount_paise ELSE 0 END), 0) as cashback_earned_paise', [
                WalletTransactionSource::Cashback->value,
                WalletTransactionType::Credit->value,
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN source = ? AND type = ? THEN amount_paise ELSE 0 END), 0) as referral_earned_paise', [
                WalletTransactionSource::Referral->value,
                WalletTransactionType::Credit->value,
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN source = ? AND type = ? THEN amount_paise ELSE 0 END), 0) as used_on_orders_paise', [
                WalletTransactionSource::OrderPayment->value,
                WalletTransactionType::Debit->value,
            ])
            ->first();

        $query = WalletTransaction::query()
            ->with('order:id,order_code')
            ->where('wallet_id', $walletId);

        if ($normalizedFilter === 'earned') {
            $query->where('type', WalletTransactionType::Credit->value)
                ->whereIn('source', [
                    WalletTransactionSource::Cashback->value,
                    WalletTransactionSource::Referral->value,
                    WalletTransactionSource::AdminAdjustment->value,
                ]);
        } elseif ($normalizedFilter === 'spent') {
            $query->where('type', WalletTransactionType::Debit->value);
        } elseif ($normalizedFilter === 'refunds') {
            $query->where('source', WalletTransactionSource::Refund->value);
        }

        $rows = $query
            ->orderByDesc('id')
            ->limit($safeLimit + 1)
            ->get();

        $hasMore = $rows->count() > $safeLimit;
        $transactions = $rows->take($safeLimit)->values();

        return [
            'filter' => $normalizedFilter,
            'transactions' => $transactions,
            'has_more' => $hasMore,
            'has_any_transactions' => ((int) ($agg->total_count ?? 0)) > 0,
            'stats' => [
                'cashback_earned_paise' => (int) ($agg->cashback_earned_paise ?? 0),
                'referral_earned_paise' => (int) ($agg->referral_earned_paise ?? 0),
                'used_on_orders_paise' => (int) ($agg->used_on_orders_paise ?? 0),
            ],
        ];
    }

    /**
     * @return array{title: string, icon: string, tone: string, signed_amount: string, balance_after: string, date_label: string, month_label: string}
     */
    public static function presentTransaction(WalletTransaction $transaction, bool $cashbackVisible): array
    {
        $isCredit = $transaction->isCredit();
        $isReversal = $transaction->source === WalletTransactionSource::Reversal
            || ($transaction->source === WalletTransactionSource::Referral && ! $isCredit);

        $title = match ($transaction->source) {
            WalletTransactionSource::Cashback => $cashbackVisible ? 'Cashback earned' : 'Wallet credit',
            WalletTransactionSource::Referral => $isCredit ? 'Referral reward' : 'Referral reversal',
            WalletTransactionSource::OrderPayment => 'Paid from wallet',
            WalletTransactionSource::Refund => 'Refund to wallet',
            WalletTransactionSource::AdminAdjustment => 'Adjustment by '.brand()->name(),
            WalletTransactionSource::Reversal => $cashbackVisible ? 'Cashback reversed' : 'Wallet adjustment',
        };

        $icon = match ($transaction->source) {
            WalletTransactionSource::Cashback => 'gift',
            WalletTransactionSource::Referral => $isCredit ? 'people' : 'minus-circle',
            WalletTransactionSource::OrderPayment => 'bag',
            WalletTransactionSource::Refund => 'undo',
            WalletTransactionSource::AdminAdjustment => 'sliders',
            WalletTransactionSource::Reversal => 'minus-circle',
        };

        $tone = $isReversal ? 'reversal' : ($isCredit ? 'credit' : 'debit');
        $createdIst = $transaction->created_at?->timezone('Asia/Kolkata');

        return [
            'title' => $title,
            'icon' => $icon,
            'tone' => $tone,
            'signed_amount' => ($isCredit ? '+' : '−').self::formatPaise((int) $transaction->amount_paise),
            'balance_after' => self::formatPaise((int) $transaction->balance_after_paise),
            'date_label' => $createdIst?->format('j M Y, g:i A') ?? '',
            'month_label' => $createdIst?->format('F Y') ?? 'Earlier',
        ];
    }

    /**
     * Locks the wallet row until the surrounding transaction ends. Used by checkout finalize so that a balance
     * verified before an order is placed cannot change before the debit.
     */
    public function lockedWalletFor(User $user): Wallet
    {
        $walletId = $this->walletFor($user)->id;

        return Wallet::query()->whereKey($walletId)->lockForUpdate()->firstOrFail();
    }

    public function credit(
        User $user,
        int $amountPaise,
        WalletTransactionSource $source,
        string $idempotencyKey,
        ?string $note = null,
        ?Order $order = null,
        ?OrderRefund $refund = null,
        ?User $createdBy = null,
    ): WalletTransaction {
        return $this->apply($user, WalletTransactionType::Credit, $amountPaise, $source, $idempotencyKey, $note, $order, $refund, $createdBy);
    }

    /**
     * @throws InsufficientWalletBalanceException when the balance cannot cover the amount
     */
    public function debit(
        User $user,
        int $amountPaise,
        WalletTransactionSource $source,
        string $idempotencyKey,
        ?string $note = null,
        ?Order $order = null,
        ?OrderRefund $refund = null,
        ?User $createdBy = null,
    ): WalletTransaction {
        return $this->apply($user, WalletTransactionType::Debit, $amountPaise, $source, $idempotencyKey, $note, $order, $refund, $createdBy);
    }

    /**
     * Take back up to $amountPaise (a cashback reversal) without ever going below zero. When the customer already
     * spent part of it only what is left is taken back and the shortfall is written to the audit log. When only part
     * could be taken back, $partialNote replaces $note as the ledger reason. The row's source is "reversal" for
     * cashback and "referral" for a taken-back referral reward.
     *
     * @return array{transaction: ?WalletTransaction, reversed_paise: int, shortfall_paise: int}
     */
    public function reverse(
        User $user,
        int $amountPaise,
        string $idempotencyKey,
        ?string $note = null,
        ?Order $order = null,
        ?OrderRefund $refund = null,
        ?User $createdBy = null,
        ?string $partialNote = null,
        WalletTransactionSource $source = WalletTransactionSource::Reversal,
    ): array {
        $this->assertPositive($amountPaise);
        $cleanKey = $this->cleanKey($idempotencyKey);

        $walletId = $this->walletFor($user)->id;

        return DB::transaction(function () use ($user, $walletId, $amountPaise, $cleanKey, $note, $partialNote, $order, $refund, $createdBy, $source): array {
            $wallet = Wallet::query()->whereKey($walletId)->lockForUpdate()->firstOrFail();

            $existing = $this->existingTransaction($cleanKey);
            if ($existing !== null) {
                return [
                    'transaction' => $existing,
                    'reversed_paise' => (int) $existing->amount_paise,
                    'shortfall_paise' => max(0, $amountPaise - (int) $existing->amount_paise),
                ];
            }

            $reversible = min($amountPaise, (int) $wallet->balance_paise);
            $shortfall = $amountPaise - $reversible;

            $transaction = null;
            if ($reversible > 0) {
                $reason = $shortfall > 0 && $partialNote !== null ? $partialNote : $note;
                $transaction = $this->apply($user, WalletTransactionType::Debit, $reversible, $source, $cleanKey, $reason, $order, $refund, $createdBy);
            }

            if ($shortfall > 0) {
                $this->auditLogger->log(
                    action: 'wallet.reversal_shortfall',
                    subject: $wallet,
                    targetLabel: 'Wallet of user #'.$user->id,
                    newState: [
                        'requested_paise' => $amountPaise,
                        'reversed_paise' => $reversible,
                        'shortfall_paise' => $shortfall,
                        'order_id' => $order?->id,
                        'order_refund_id' => $refund?->id,
                    ],
                    reason: 'The customer had already spent part of the cashback that had to be reversed.',
                );
            }

            return ['transaction' => $transaction, 'reversed_paise' => $reversible, 'shortfall_paise' => $shortfall];
        }, 5);
    }

    private function apply(
        User $user,
        WalletTransactionType $type,
        int $amountPaise,
        WalletTransactionSource $source,
        string $idempotencyKey,
        ?string $note,
        ?Order $order,
        ?OrderRefund $refund,
        ?User $createdBy,
    ): WalletTransaction {
        $this->assertPositive($amountPaise);
        $cleanKey = $this->cleanKey($idempotencyKey);

        $walletId = $this->walletFor($user)->id;

        return DB::transaction(function () use ($user, $walletId, $type, $amountPaise, $source, $cleanKey, $note, $order, $refund, $createdBy): WalletTransaction {
            $wallet = Wallet::query()->whereKey($walletId)->lockForUpdate()->firstOrFail();

            $existing = $this->existingTransaction($cleanKey);
            if ($existing !== null) {
                if ((int) $existing->wallet_id !== (int) $wallet->id
                    || $existing->type !== $type
                    || (int) $existing->amount_paise !== $amountPaise) {
                    throw new LogicException('Wallet idempotency key was already used for a different transaction.');
                }

                return $existing;
            }

            $balance = (int) $wallet->balance_paise;
            if ($type === WalletTransactionType::Debit && $balance < $amountPaise) {
                throw InsufficientWalletBalanceException::forAmount($amountPaise, $balance);
            }

            $balanceAfter = $type === WalletTransactionType::Credit ? $balance + $amountPaise : $balance - $amountPaise;

            $transaction = WalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'type' => $type,
                'amount_paise' => $amountPaise,
                'balance_after_paise' => $balanceAfter,
                'source' => $source,
                'order_id' => $order?->id,
                'order_refund_id' => $refund?->id,
                'idempotency_key' => $cleanKey,
                'note' => $note !== null ? mb_substr(trim($note), 0, 255) : null,
                'created_by' => $createdBy?->id,
            ]);

            $wallet->update(['balance_paise' => $balanceAfter]);

            $this->auditLogger->log(
                action: 'wallet.'.$type->value,
                subject: $wallet,
                targetLabel: 'Wallet of user #'.$user->id,
                previousState: ['balance_paise' => $balance],
                newState: [
                    'balance_paise' => $balanceAfter,
                    'amount_paise' => $amountPaise,
                    'source' => $source->value,
                    'order_id' => $order?->id,
                    'order_refund_id' => $refund?->id,
                    'idempotency_key' => $cleanKey,
                ],
                reason: $note,
            );

            return $transaction;
        }, 5);
    }

    /**
     * Must be called after the wallet row lock is held and before any other plain read of this transaction, so
     * the consistent snapshot is taken after the previous holder of the lock has committed.
     */
    private function existingTransaction(string $cleanKey): ?WalletTransaction
    {
        return WalletTransaction::query()->where('idempotency_key', $cleanKey)->first();
    }

    private function assertPositive(int $amountPaise): void
    {
        if ($amountPaise <= 0) {
            throw ValidationException::withMessages(['amount_paise' => 'Wallet amount must be greater than zero.']);
        }
    }

    private function cleanKey(string $idempotencyKey): string
    {
        $key = trim($idempotencyKey);
        if ($key === '' || mb_strlen($key) > 120) {
            throw ValidationException::withMessages(['idempotency_key' => 'A wallet idempotency key of 1-120 characters is required.']);
        }

        return $key;
    }
}
