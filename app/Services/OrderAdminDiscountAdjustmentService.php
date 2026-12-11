<?php

namespace App\Services;

use App\Enums\OrderAdminAdjustmentStatus;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Models\OrderAdminAdjustment;
use App\Models\OrderAdminAdjustmentAllocation;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderAdminDiscountAdjustmentService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SystemSettingService $systemSettings,
    ) {}

    public function apply(User $actor, Order $order, int $amountPaise, string $reason): OrderAdminAdjustment
    {
        $reason = trim($reason);
        if ($amountPaise <= 0) {
            throw ValidationException::withMessages([
                'amount_paise' => 'Adjustment amount must be greater than zero.',
            ]);
        }
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A non-empty reason is required.',
            ]);
        }

        return DB::transaction(function () use ($actor, $order, $amountPaise, $reason): OrderAdminAdjustment {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($lockedOrder);

            $items = OrderItem::query()
                ->where('order_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'Order has no items to allocate an adjustment.',
                ]);
            }

            $weights = [];
            $basisTotal = 0;
            foreach ($items as $item) {
                $promoNet = $this->itemPromoNetPaise($item);
                $remaining = $promoNet - (int) $item->admin_adjustment_paise;
                if ($remaining > 0) {
                    $weights[] = [
                        'item' => $item,
                        'remaining' => $remaining,
                        'promo_net' => $promoNet,
                    ];
                    $basisTotal += $remaining;
                }
            }

            if ($amountPaise > $basisTotal) {
                throw ValidationException::withMessages([
                    'amount_paise' => "Adjustment exceeds remaining eligible merchandise ({$basisTotal} paise).",
                ]);
            }

            $allocations = $this->allocateLargestRemainder($weights, $amountPaise);

            foreach ($allocations as $row) {
                $existing = (int) $row['item']->admin_adjustment_paise;
                if ($existing + $row['share'] > $row['promo_net']) {
                    throw ValidationException::withMessages([
                        'amount_paise' => 'Allocation would exceed an item promo net ceiling.',
                    ]);
                }
            }

            $newOrderAdmin = (int) $lockedOrder->admin_adjustment_paise + $amountPaise;
            $merchandiseNet = (int) $lockedOrder->subtotal_paise
                - (int) $lockedOrder->discount_paise
                - $newOrderAdmin;

            if ($merchandiseNet < 0) {
                throw ValidationException::withMessages([
                    'amount_paise' => 'Adjustment would make merchandise net negative.',
                ]);
            }

            $mov = $this->systemSettings->minimumOrderValuePaise();
            if ($merchandiseNet < $mov) {
                throw ValidationException::withMessages([
                    'amount_paise' => 'Adjustment would push merchandise net below the ₹'.number_format($mov / 100, 2).' minimum.',
                ]);
            }

            $adjustment = OrderAdminAdjustment::query()->create([
                'order_id' => $lockedOrder->id,
                'amount_paise' => $amountPaise,
                'reason' => $reason,
                'status' => OrderAdminAdjustmentStatus::Active->value,
                'created_by' => $actor->id,
            ]);

            foreach ($allocations as $row) {
                if ($row['share'] <= 0) {
                    continue;
                }

                OrderAdminAdjustmentAllocation::query()->create([
                    'adjustment_id' => $adjustment->id,
                    'order_item_id' => $row['item']->id,
                    'amount_paise' => $row['share'],
                ]);

                $row['item']->admin_adjustment_paise = (int) $row['item']->admin_adjustment_paise + $row['share'];
                $row['item']->save();
            }

            $lockedOrder->admin_adjustment_paise = $newOrderAdmin;
            $lockedOrder->payable_amount_paise = $merchandiseNet + (int) $lockedOrder->delivery_charge_paise;
            $lockedOrder->updated_by = $actor->id;
            $lockedOrder->save();

            $this->auditLogger->log(
                action: 'order.admin_adjustment_applied',
                subject: $adjustment,
                targetLabel: $lockedOrder->order_code,
                newState: [
                    'amount_paise' => $amountPaise,
                    'reason' => $reason,
                    'order_admin_adjustment_paise' => $newOrderAdmin,
                ],
            );

            return $adjustment->fresh(['allocations']) ?? $adjustment;
        });
    }

    public function void(User $actor, OrderAdminAdjustment $adjustment, string $voidReason): OrderAdminAdjustment
    {
        $voidReason = trim($voidReason);
        if ($voidReason === '') {
            throw ValidationException::withMessages([
                'void_reason' => 'A non-empty void reason is required.',
            ]);
        }

        return DB::transaction(function () use ($actor, $adjustment, $voidReason): OrderAdminAdjustment {
            $locked = OrderAdminAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === OrderAdminAdjustmentStatus::Voided) {
                return $locked;
            }

            $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($order);

            $allocations = OrderAdminAdjustmentAllocation::query()
                ->where('adjustment_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $itemIds = $allocations->pluck('order_item_id')->all();
            $items = OrderItem::query()
                ->whereIn('id', $itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($allocations as $allocation) {
                $item = $items->get($allocation->order_item_id);
                if ($item === null) {
                    continue;
                }
                $item->admin_adjustment_paise = max(0, (int) $item->admin_adjustment_paise - (int) $allocation->amount_paise);
                $item->save();
            }

            $locked->status = OrderAdminAdjustmentStatus::Voided->value;
            $locked->voided_by = $actor->id;
            $locked->voided_at = now();
            $locked->void_reason = $voidReason;
            $locked->save();

            $order->admin_adjustment_paise = max(0, (int) $order->admin_adjustment_paise - (int) $locked->amount_paise);
            $merchandiseNet = (int) $order->subtotal_paise - (int) $order->discount_paise - (int) $order->admin_adjustment_paise;
            $order->payable_amount_paise = $merchandiseNet + (int) $order->delivery_charge_paise;
            $order->updated_by = $actor->id;
            $order->save();

            $this->auditLogger->log(
                action: 'order.admin_adjustment_voided',
                subject: $locked,
                targetLabel: $order->order_code,
                previousState: ['status' => OrderAdminAdjustmentStatus::Active->value],
                newState: [
                    'status' => OrderAdminAdjustmentStatus::Voided->value,
                    'void_reason' => $voidReason,
                    'order_admin_adjustment_paise' => $order->admin_adjustment_paise,
                ],
            );

            return $locked->fresh(['allocations']) ?? $locked;
        });
    }

    private function assertMutable(Order $order): void
    {
        $paymentStatus = $order->payment_status instanceof OrderPaymentStatus
            ? $order->payment_status
            : OrderPaymentStatus::from((string) $order->payment_status);

        if ($paymentStatus === OrderPaymentStatus::Pending || $this->hasInFlightPaymentAttempt($order)) {
            throw ValidationException::withMessages([
                'order' => 'Admin adjustments are blocked while a payment attempt is in flight.',
            ]);
        }

        if (! in_array($paymentStatus, [OrderPaymentStatus::Unpaid, OrderPaymentStatus::Failed], true)) {
            throw ValidationException::withMessages([
                'order' => 'Admin adjustments are only allowed before payment capture.',
            ]);
        }
    }

    private function hasInFlightPaymentAttempt(Order $order): bool
    {
        return OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [
                OrderPaymentRecordStatus::Initiated->value,
                OrderPaymentRecordStatus::Pending->value,
            ])
            ->exists();
    }

    private function itemPromoNetPaise(OrderItem $item): int
    {
        if ($item->net_line_paise !== null) {
            return (int) $item->net_line_paise;
        }

        return max(
            0,
            (int) $item->line_subtotal_paise
            - (int) $item->deal_discount_paise
            - (int) $item->main_coupon_discount_paise
            - (int) $item->alternative_coupon_discount_paise,
        );
    }

    /**
     * @param  list<array{item: OrderItem, remaining: int, promo_net: int}>  $weights
     * @return list<array{item: OrderItem, share: int, promo_net: int}>
     */
    private function allocateLargestRemainder(array $weights, int $amountPaise): array
    {
        usort($weights, function (array $a, array $b): int {
            $remCmp = $b['remaining'] <=> $a['remaining'];
            if ($remCmp !== 0) {
                return $remCmp;
            }

            return (int) $a['item']->id <=> (int) $b['item']->id;
        });

        $basisTotal = array_sum(array_column($weights, 'remaining'));
        $result = [];
        $assigned = 0;
        $remainders = [];

        foreach ($weights as $index => $row) {
            $exact = ($amountPaise * $row['remaining']) / $basisTotal;
            $floor = (int) floor($exact);
            $result[$index] = [
                'item' => $row['item'],
                'share' => $floor,
                'promo_net' => $row['promo_net'],
            ];
            $assigned += $floor;
            $remainders[] = [
                'index' => $index,
                'fraction' => $exact - $floor,
                'remaining' => $row['remaining'],
                'item_id' => (int) $row['item']->id,
            ];
        }

        $leftover = $amountPaise - $assigned;
        usort($remainders, function (array $a, array $b): int {
            $fracCmp = $b['fraction'] <=> $a['fraction'];
            if ($fracCmp !== 0) {
                return $fracCmp;
            }

            $remCmp = $b['remaining'] <=> $a['remaining'];
            if ($remCmp !== 0) {
                return $remCmp;
            }

            return $a['item_id'] <=> $b['item_id'];
        });

        foreach ($remainders as $entry) {
            if ($leftover <= 0) {
                break;
            }
            $result[$entry['index']]['share']++;
            $leftover--;
        }

        return array_values($result);
    }
}
