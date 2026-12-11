<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundAllocation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OrderMerchandiseRefundAccounting
{
    /**
     * @param  Collection<int, OrderItem>  $items
     * @param  list<array{order_item_id: int, amount_paise: int, qty_milli?: int}>|null  $explicitAllocations
     * @return list<array{order_item_id: int, amount_paise: int, qty_milli: int}>
     */
    public function resolveRefundAllocations(Collection $items, int $refundAmountPaise, ?array $explicitAllocations): array
    {
        $itemsById = $items->keyBy('id');

        if ($explicitAllocations !== null && $explicitAllocations !== []) {
            $resolved = [];
            $merchandiseTotal = 0;

            foreach ($explicitAllocations as $index => $row) {
                $itemId = (int) ($row['order_item_id'] ?? 0);
                $amount = (int) ($row['amount_paise'] ?? 0);
                $qtyMilli = (int) ($row['qty_milli'] ?? 0);

                /** @var OrderItem|null $item */
                $item = $itemsById->get($itemId);
                if ($item === null) {
                    throw ValidationException::withMessages([
                        "item_allocations.{$index}.order_item_id" => 'Order item does not belong to this order.',
                    ]);
                }
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        "item_allocations.{$index}.amount_paise" => 'Allocation amount must be greater than zero.',
                    ]);
                }
                if ($amount > $item->refundableMerchandisePaise()) {
                    throw ValidationException::withMessages([
                        "item_allocations.{$index}.amount_paise" => 'Allocation exceeds remaining refundable merchandise for this item.',
                    ]);
                }
                if ($qtyMilli < 0 || $qtyMilli > $item->remainingRefundableQtyMilli()) {
                    throw ValidationException::withMessages([
                        "item_allocations.{$index}.qty_milli" => 'Refund quantity exceeds remaining refundable quantity for this item.',
                    ]);
                }

                $resolved[] = [
                    'order_item_id' => $itemId,
                    'amount_paise' => $amount,
                    'qty_milli' => $qtyMilli,
                ];
                $merchandiseTotal += $amount;
            }

            if ($merchandiseTotal > $refundAmountPaise) {
                throw ValidationException::withMessages([
                    'item_allocations' => 'Sum of merchandise allocations exceeds the refund amount.',
                ]);
            }

            return $resolved;
        }

        return $this->autoAllocateMerchandise($items, $refundAmountPaise);
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return list<array{order_item_id: int, amount_paise: int, qty_milli: int}>
     */
    public function autoAllocateMerchandise(Collection $items, int $refundAmountPaise): array
    {
        $weights = [];
        $basis = 0;
        foreach ($items->sortBy('id') as $item) {
            $remaining = $item->refundableMerchandisePaise();
            if ($remaining > 0) {
                $weights[] = ['item' => $item, 'remaining' => $remaining];
                $basis += $remaining;
            }
        }

        if ($basis <= 0 || $refundAmountPaise <= 0) {
            return [];
        }

        $merchandiseToAllocate = min($refundAmountPaise, $basis);

        usort($weights, function (array $a, array $b): int {
            $cmp = $b['remaining'] <=> $a['remaining'];
            if ($cmp !== 0) {
                return $cmp;
            }

            return (int) $a['item']->id <=> (int) $b['item']->id;
        });

        $assigned = 0;
        $floors = [];
        $remainders = [];
        foreach ($weights as $index => $row) {
            $exact = ($merchandiseToAllocate * $row['remaining']) / $basis;
            $floor = (int) floor($exact);
            $floors[$index] = $floor;
            $assigned += $floor;
            $remainders[] = [
                'index' => $index,
                'fraction' => $exact - $floor,
                'remaining' => $row['remaining'],
                'item_id' => (int) $row['item']->id,
            ];
        }

        $leftover = $merchandiseToAllocate - $assigned;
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
            $floors[$entry['index']]++;
            $leftover--;
        }

        $resolved = [];
        foreach ($weights as $index => $row) {
            $share = $floors[$index];
            if ($share <= 0) {
                continue;
            }
            /** @var OrderItem $item */
            $item = $row['item'];
            $resolved[] = [
                'order_item_id' => $item->id,
                'amount_paise' => $share,
                'qty_milli' => 0,
            ];
        }

        return $resolved;
    }

    /**
     * @param  list<array{order_item_id: int, amount_paise: int, qty_milli: int}>  $allocations
     * @param  Collection<int, OrderItem>  $items
     */
    public function applyRefundAllocations(OrderRefund $refund, Collection $items, array $allocations): void
    {
        $itemsById = $items->keyBy('id');

        foreach ($allocations as $row) {
            /** @var OrderItem $item */
            $item = $itemsById->get($row['order_item_id']);
            OrderRefundAllocation::query()->create([
                'order_refund_id' => $refund->id,
                'order_item_id' => $row['order_item_id'],
                'amount_paise' => $row['amount_paise'],
                'qty_milli' => $row['qty_milli'],
            ]);

            $item->refunded_merchandise_paise = (int) $item->refunded_merchandise_paise + $row['amount_paise'];
            $item->refunded_qty_milli = (int) $item->refunded_qty_milli + $row['qty_milli'];
            $item->save();
        }
    }

    public function reverseRefundAllocations(OrderRefund $refund): void
    {
        $allocations = OrderRefundAllocation::query()
            ->where('order_refund_id', $refund->id)
            ->whereNull('released_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($allocations->isEmpty()) {
            return;
        }

        $itemIds = $allocations->pluck('order_item_id')->all();
        $items = OrderItem::query()->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $now = now();

        foreach ($allocations as $allocation) {
            /** @var OrderItem|null $item */
            $item = $items->get($allocation->order_item_id);
            if ($item === null) {
                $allocation->released_at = $now;
                $allocation->save();

                continue;
            }
            $item->refunded_merchandise_paise = max(0, (int) $item->refunded_merchandise_paise - (int) $allocation->amount_paise);
            $item->refunded_qty_milli = max(0, (int) $item->refunded_qty_milli - (int) $allocation->qty_milli);
            $item->save();

            $allocation->released_at = $now;
            $allocation->save();
        }
    }

    /**
     * Consume merchandise + qty for a quantity-based return line.
     */
    public function consumeReturnQuantity(OrderItem $item, int $qtyMilli, string $field): int
    {
        if ($qtyMilli <= 0) {
            return 0;
        }

        $remainingQty = $item->remainingRefundableQtyMilli();
        if ($qtyMilli > $remainingQty) {
            throw ValidationException::withMessages([
                $field => 'Return quantity exceeds remaining refundable quantity for this item.',
            ]);
        }

        $orderedQty = $item->orderedQtyMilli();
        $merchandiseNet = $item->merchandiseNetPaise();
        $alreadyRefunded = (int) $item->refunded_merchandise_paise;
        $refundable = max(0, $merchandiseNet - $alreadyRefunded);

        if ($orderedQty <= 0) {
            throw ValidationException::withMessages([
                $field => 'Order item has no refundable quantity basis.',
            ]);
        }

        // Proportional share of merchandise net for this qty, then cap by remaining refundable.
        $rawShare = intdiv(($merchandiseNet * $qtyMilli) + intdiv($orderedQty, 2), $orderedQty);
        $share = min($rawShare, $refundable);

        if ($share > $refundable) {
            throw ValidationException::withMessages([
                $field => 'Return would exceed remaining refundable merchandise for this item.',
            ]);
        }

        $item->refunded_qty_milli = (int) $item->refunded_qty_milli + $qtyMilli;
        $item->refunded_merchandise_paise = (int) $item->refunded_merchandise_paise + $share;
        $item->save();

        return $share;
    }

    public function lockOrderItems(Order $order): Collection
    {
        return OrderItem::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }
}
