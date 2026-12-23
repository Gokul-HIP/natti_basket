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
