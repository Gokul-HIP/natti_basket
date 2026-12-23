<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\ProductCashbackType;
use App\Enums\WalletTransactionSource;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundAllocation;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Product cashback. The amount is snapshotted on each order item when the order is created, credited to the
 * customer's wallet once when the order is delivered, and taken back (never below zero) when merchandise is
 * refunded after that.
 *
 * Decision: cashback is computed on the item's paid line value (net_line_paise, after coupon allocation) and does
 * not exclude the part of the order that was paid from the wallet, so no per-line wallet split is needed.
 */
class OrderCashbackService
{
    public function __construct(private readonly WalletService $wallets) {}

    public static function creditKey(Order $order): string
    {
        return 'cashback-order-'.$order->id;
    }

    /**
     * Cashback for one order line: percent is basis points of the line, fixed is paise per unit. Never more than the line.
     */
    public function snapshotPaise(?Product $product, int $netLinePaise, int $units): int
    {
        if ($product === null || $netLinePaise <= 0 || $units <= 0) {
            return 0;
        }

        $value = (int) $product->cashback_value;
        $raw = match ($product->cashback_type) {
            ProductCashbackType::Percent => intdiv($netLinePaise * $value, 10000),
            ProductCashbackType::Fixed => $value * $units,
            default => 0,
        };

        return max(0, min($netLinePaise, $raw));
    }

    /**
     * Whether an order whose items total (after discounts, without delivery) is this amount earns cashback at all:
     * the global switch must be on and the minimum order rule met. Evaluated once, when the order is created.
     */
    public function orderQualifiesForCashback(int $itemsNetPaise): bool
    {
        if (! CashbackSettings::enabled()) {
            return false;
        }

        return $itemsNetPaise >= CashbackSettings::minimumOrderPaise();
    }

    /**
     * Whether any open cart row belongs to a product that pays cashback.
     */
    public function cartHasCashbackItems(User $user): bool
    {
        return CartItem::query()
            ->whereNull('committed_order_id')
            ->whereHas('cart', fn ($query) => $query->where('user_id', $user->id))
            ->whereHas('product', function ($query): void {
                $query->whereIn('cashback_type', [ProductCashbackType::Percent->value, ProductCashbackType::Fixed->value])
                    ->where('cashback_value', '>', 0);
            })
            ->exists();
    }

    /**
     * The "Add ₹X more to earn cashback" hint. Null unless cashback is on, a minimum is set, the cart holds a
     * cashback item and the items total (after discounts) is still below that minimum.
     *
     * @param  int|null  $itemsNetPaise  Items total after discounts; priced from the cart when omitted.
     * @return array{minimum_paise: int, shortfall_paise: int}|null
     */
    public function minimumHintFor(User $user, ?int $itemsNetPaise = null): ?array
    {
        if (! CashbackSettings::enabled()) {
            return null;
        }

        $minimum = CashbackSettings::minimumOrderPaise();
        if ($minimum <= 0 || ! $this->cartHasCashbackItems($user)) {
            return null;
        }

        $net = $itemsNetPaise ?? (int) app(StorefrontCartPromotionService::class)->priceForUser($user, null)['merchandise_net_paise'];
        if ($net >= $minimum) {
            return null;
        }

        return ['minimum_paise' => $minimum, 'shortfall_paise' => $minimum - $net];
    }

    /**
     * What a customer is told about this order's cashback. Null when cashback is switched off, the order earns none,
     * or it will never be paid (cancelled or unpaid).
     *
     * @return array{state: string, amount_paise: int}|null state is "pending" before delivery and "credited" after
     */
    public function customerNoticeFor(Order $order): ?array
    {
        if (! CashbackSettings::enabled()) {
            return null;
        }

        $earned = (int) OrderItem::query()->where('order_id', $order->id)->sum('cashback_paise');
        if ($earned <= 0) {
            return null;
        }

        $credit = WalletTransaction::query()->where('idempotency_key', self::creditKey($order))->first();
        if ($credit !== null) {
            return ['state' => 'credited', 'amount_paise' => (int) $credit->amount_paise];
        }

        if ($order->cancelled_at !== null) {
            return ['state' => 'cancelled', 'amount_paise' => $earned];
        }

        if (! in_array($order->payment_status, [OrderPaymentStatus::Paid, OrderPaymentStatus::PartiallyRefunded], true)) {
            return null;
        }

        return ['state' => 'pending', 'amount_paise' => $earned];
    }

    /**
     * The customer's cashback that is still on its way (paid, not delivered, not cancelled), one entry per order,
     * and the recent orders whose pending cashback was cancelled. Null when cashback is switched off or there is
     * nothing to show. Read-only: nothing is credited until delivery.
     *
     * @return array{total_paise: int, orders: list<array{order_code: string, amount_paise: int}>, cancelled: list<array{order_code: string, amount_paise: int}>}|null
     */
    public function pendingCashbackFor(User $user): ?array
    {
        if (! CashbackSettings::enabled()) {
            return null;
        }

        $base = fn () => Order::query()
            ->whereHas('customerProfile', fn ($query) => $query->where('user_id', $user->id))
            ->withSum('items as cashback_total_paise', 'cashback_paise')
            ->having('cashback_total_paise', '>', 0);

        $pending = $base()
            ->whereNull('cancelled_at')
            ->whereNull('delivered_at')
            ->whereIn('payment_status', [OrderPaymentStatus::Paid->value, OrderPaymentStatus::PartiallyRefunded->value])
            ->orderByDesc('id')
            ->get(['id', 'order_code']);

        $cancelled = $base()
            ->whereNotNull('cancelled_at')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('wallet_transactions')
                    ->whereColumn('wallet_transactions.order_id', 'orders.id')
                    ->where('wallet_transactions.source', WalletTransactionSource::Cashback->value);
            })
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'order_code']);

        $lines = fn ($orders): array => $orders
            ->map(fn (Order $order): array => ['order_code' => (string) $order->order_code, 'amount_paise' => (int) $order->cashback_total_paise])
            ->values()
            ->all();

        $total = (int) $pending->sum('cashback_total_paise');
        $cancelledLines = $lines($cancelled);

        if ($total <= 0 && $cancelledLines === []) {
            return null;
        }

        return ['total_paise' => $total, 'orders' => $lines($pending), 'cancelled' => $cancelledLines];
    }

    /**
     * Cashback totals straight from the wallet ledger and the order snapshots.
     *
     * @return array{credited_paise: int, reversed_paise: int, net_paise: int, pending_paise: int, wallet_balance_paise: int}
     */
    public function ledgerTotals(): array
    {
        $credited = (int) WalletTransaction::query()->where('source', WalletTransactionSource::Cashback->value)->sum('amount_paise');
        $reversed = (int) WalletTransaction::query()->where('source', WalletTransactionSource::Reversal->value)->sum('amount_paise');

        $pending = (int) OrderItem::query()
            ->whereHas('order', function ($query): void {
                $query->whereNull('cancelled_at')
                    ->whereNull('delivered_at')
                    ->whereIn('payment_status', [OrderPaymentStatus::Paid->value, OrderPaymentStatus::PartiallyRefunded->value]);
            })
            ->sum('cashback_paise');

        return [
            'credited_paise' => $credited,
            'reversed_paise' => $reversed,
            'net_paise' => $credited - $reversed,
            'pending_paise' => $pending,
            'wallet_balance_paise' => (int) Wallet::query()->sum('balance_paise'),
        ];
    }

    /**
     * Wallet figures for one customer: balance, cashback earned and reversed, spent from the wallet, refunded to it.
     *
     * @return array{balance_paise: int, cashback_earned_paise: int, cashback_reversed_paise: int, spent_paise: int, refunded_paise: int}
     */
    public function customerWalletSummary(User $user): array
    {
        $wallet = $this->wallets->walletFor($user);
        $sum = fn (WalletTransactionSource $source): int => (int) WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('source', $source->value)
            ->sum('amount_paise');

        return [
            'balance_paise' => (int) $wallet->balance_paise,
            'cashback_earned_paise' => $sum(WalletTransactionSource::Cashback),
            'cashback_reversed_paise' => $sum(WalletTransactionSource::Reversal),
            'spent_paise' => $sum(WalletTransactionSource::OrderPayment),
            'refunded_paise' => $sum(WalletTransactionSource::Refund),
        ];
    }

    /**
     * Credit the order's cashback once, when it has just been delivered. Cashback for merchandise that was already
     * refunded before delivery is withheld. Runs inside the delivery transaction with the order row locked.
     */
    public function creditForDeliveredOrder(Order $order, ?User $actor = null): ?WalletTransaction
    {
        if ($order->cancelled_at !== null
            || ! in_array($order->payment_status, [OrderPaymentStatus::Paid, OrderPaymentStatus::PartiallyRefunded], true)) {
            return null;
        }

        $user = $order->customerProfile?->user;
        if ($user === null) {
            return null;
        }

        $items = OrderItem::query()
            ->where('order_id', $order->id)
            ->where('cashback_paise', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($items->isEmpty()) {
            return null;
        }

        $processedByItem = $this->processedRefundedMerchandiseByItem($order);
        $eligible = 0;

        foreach ($items as $item) {
            $withheld = $this->reversalTarget($item, (int) ($processedByItem[$item->id] ?? 0));
            if ($withheld !== (int) $item->cashback_reversed_paise) {
                $item->update(['cashback_reversed_paise' => $withheld]);
            }
            $eligible += (int) $item->cashback_paise - $withheld;
        }

        if ($eligible <= 0) {
            return null;
        }

        return $this->wallets->credit(
            $user,
            $eligible,
            WalletTransactionSource::Cashback,
            self::creditKey($order),
            "Cashback for order {$order->order_code}",
            $order,
            null,
            $actor,
        );
    }

    /**
     * After a refund is processed, take back the cashback that matches the merchandise refunded so far. Only
     * orders whose cashback was already credited are touched. Cumulative per item, so it is safe to call twice.
     *
     * @return array{reversed_paise: int, shortfall_paise: int}
     */
    public function reverseForProcessedRefund(Order $order, OrderRefund $refund, ?User $actor = null): array
    {
        $none = ['reversed_paise' => 0, 'shortfall_paise' => 0];

        $credited = WalletTransaction::query()->where('idempotency_key', self::creditKey($order))->exists();
        $user = $order->customerProfile?->user;
        if (! $credited || $user === null) {
            return $none;
        }

        return DB::transaction(function () use ($order, $refund, $user, $actor, $none): array {
            $items = OrderItem::query()
                ->where('order_id', $order->id)
                ->where('cashback_paise', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $processedByItem = $this->processedRefundedMerchandiseByItem($order);
            $toTakeBack = 0;

            foreach ($items as $item) {
                $target = $this->reversalTarget($item, (int) ($processedByItem[$item->id] ?? 0));
                $delta = $target - (int) $item->cashback_reversed_paise;
                if ($delta > 0) {
                    $item->update(['cashback_reversed_paise' => $target]);
                    $toTakeBack += $delta;
                }
            }

            if ($toTakeBack <= 0) {
                return $none;
            }

            $outcome = $this->reversalOutcomePhrase($order, $refund, $processedByItem);

            $result = $this->wallets->reverse(
                $user,
                $toTakeBack,
                'cashback-reversal-refund-'.$refund->id,
                "Cashback reversed — order {$order->order_code} {$outcome}",
                $order,
                $refund,
                $actor,
                "Cashback partly reversed — order {$order->order_code} {$outcome} (part of it was already spent)",
            );

            return [
                'reversed_paise' => $result['reversed_paise'],
                'shortfall_paise' => $result['shortfall_paise'],
            ];
        }, 5);
    }

    /**
     * Admin view of one order's cashback. Always shows the real figures and reversal reasons, whether or not the
     * cashback switch is on.
     *
     * @return array{earned_paise: int, credited_paise: int, reversed_paise: int, credited: bool, cancelled: bool, reversal_reasons: list<string>}
     */
    public function summaryFor(Order $order): array
    {
        $earned = (int) OrderItem::query()->where('order_id', $order->id)->sum('cashback_paise');
        $credit = WalletTransaction::query()->where('idempotency_key', self::creditKey($order))->first();
        $reversals = WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('source', WalletTransactionSource::Reversal->value)
            ->orderBy('id')
            ->get();

        return [
            'earned_paise' => $earned,
            'credited_paise' => (int) ($credit?->amount_paise ?? 0),
            'reversed_paise' => (int) $reversals->sum('amount_paise'),
            'credited' => $credit !== null,
            'cancelled' => $credit === null && $order->cancelled_at !== null,
            'reversal_reasons' => $reversals
                ->map(fn (WalletTransaction $row): string => (string) $row->setRelation('order', $order)->displayNote())
                ->values()
                ->all(),
        ];
    }

    /**
     * Why the cashback is being taken back, in customer-readable words: "was refunded", "was partially refunded",
     * "was returned" or "was cancelled after delivery".
     *
     * @param  array<int, int>  $processedByItem
     */
    private function reversalOutcomePhrase(Order $order, OrderRefund $refund, array $processedByItem): string
    {
        $trigger = (string) $refund->trigger_type;

        if ($trigger === 'cancellation') {
            return 'was cancelled after delivery';
        }

        if ($trigger === 'delivery_failure') {
            return 'was returned';
        }

        $fullyRefunded = OrderItem::query()
            ->where('order_id', $order->id)
            ->where('net_line_paise', '>', 0)
            ->get(['id', 'net_line_paise'])
            ->every(fn (OrderItem $item): bool => (int) ($processedByItem[$item->id] ?? 0) >= (int) $item->net_line_paise);

        return $fullyRefunded ? 'was refunded' : 'was partially refunded';
    }

    /**
     * Cashback that belongs to the refunded part of a line: proportional to refunded merchandise, rounded down.
     */
    private function reversalTarget(OrderItem $item, int $processedMerchandisePaise): int
    {
        $net = (int) ($item->net_line_paise ?? 0);
        $cashback = (int) $item->cashback_paise;
        if ($net <= 0 || $processedMerchandisePaise <= 0) {
            return 0;
        }

        return min($cashback, intdiv($cashback * min($processedMerchandisePaise, $net), $net));
    }

    /**
     * @return array<int, int> order item id => merchandise paise refunded by processed refunds
     */
    private function processedRefundedMerchandiseByItem(Order $order): array
    {
        return OrderRefundAllocation::query()
            ->join('order_refunds', 'order_refunds.id', '=', 'order_refund_allocations.order_refund_id')
            ->where('order_refunds.order_id', $order->id)
            ->where('order_refunds.status', OrderRefundStatus::Processed->value)
            ->whereNull('order_refund_allocations.released_at')
            ->groupBy('order_refund_allocations.order_item_id')
            ->selectRaw('order_refund_allocations.order_item_id as item_id, SUM(order_refund_allocations.amount_paise) as total')
            ->pluck('total', 'item_id')
            ->map(static fn ($value): int => (int) $value)
            ->all();
    }
}
