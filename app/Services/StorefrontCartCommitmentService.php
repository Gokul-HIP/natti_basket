<?php

namespace App\Services;

use App\Enums\InventoryReservationStatus;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Models\CartGiftClaim;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\RazorpayPayment;
use Illuminate\Support\Facades\DB;

class StorefrontCartCommitmentService
{
    /**
     * Delete only the source rows committed to this order after verified payment and reservation.
     */
    public function clearCommittedSources(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if ($locked === null || $locked->payment_status !== OrderPaymentStatus::Paid) {
                return;
            }

            $hasActiveReservation = InventoryReservation::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $locked->id)
                ->where('status', InventoryReservationStatus::Active)
                ->exists();

            if (! $hasActiveReservation) {
                return;
            }

            CartItem::query()->where('committed_order_id', $locked->id)->delete();
            CartWeeklyBasketLine::query()->where('committed_order_id', $locked->id)->delete();
            CartGiftClaim::query()->where('committed_order_id', $locked->id)->delete();
        }, 5);
    }

    /**
     * Delete the cart lines, basket lines and gift claims that were committed to this order once it is paid.
     * Called inside the locked finalize transaction, so the browser callback, the webhook and any replay all
     * leave the same cart behind. Only rows stamped with this order are removed; anything added later stays.
     * Safe to repeat: a second call finds nothing to delete.
     */
    public function clearPaidSources(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if ($locked === null || $locked->payment_status !== OrderPaymentStatus::Paid) {
                return;
            }

            CartItem::query()->where('committed_order_id', $locked->id)->delete();
            CartWeeklyBasketLine::query()->where('committed_order_id', $locked->id)->delete();
            CartGiftClaim::query()->where('committed_order_id', $locked->id)->delete();
        }, 5);
    }

    /**
     * Release unpaid commitments. Captured or winning payments keep their stamps.
     * An existing uncommitted twin is merged for packages and baskets, then the committed row is deleted.
     */
    public function releaseUnpaidCommitments(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if ($locked === null || $this->hasCapturedFunds($locked)) {
                return;
            }

            $this->releaseCartItems($locked);
            $this->releaseBasketLines($locked);
            $this->releaseGiftClaims($locked);
        }, 5);
    }

    private function hasCapturedFunds(Order $order): bool
    {
        if (in_array($order->payment_status, [
            OrderPaymentStatus::Paid,
            OrderPaymentStatus::PartiallyRefunded,
            OrderPaymentStatus::Refunded,
        ], true)) {
            return true;
        }

        if (RazorpayPayment::query()->where('order_id', $order->id)->where('is_winning_capture', true)->exists()) {
            return true;
        }

        return OrderPayment::query()
            ->where('order_id', $order->id)
            ->where('captured_amount_paise', '>', 0)
            ->whereIn('status', [
                OrderPaymentRecordStatus::Paid->value,
                OrderPaymentRecordStatus::ReconciliationRequired->value,
            ])
            ->exists();
    }

    private function releaseCartItems(Order $order): void
    {
        $rows = CartItem::query()
            ->where('committed_order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($rows as $row) {
            $twin = CartItem::query()
                ->where('cart_id', $row->cart_id)
                ->where('product_id', $row->product_id)
                ->where('product_package_id', $row->product_package_id)
                ->whereNull('committed_order_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($twin !== null) {
                $twin->update([
                    'quantity' => (int) $twin->quantity + (int) $row->quantity,
                ]);
                $row->delete();

                continue;
            }

            $row->update(['committed_order_id' => null]);
        }
    }

    private function releaseBasketLines(Order $order): void
    {
        $rows = CartWeeklyBasketLine::query()
            ->where('committed_order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($rows as $row) {
            $twin = CartWeeklyBasketLine::query()
                ->where('cart_id', $row->cart_id)
                ->where('weekly_basket_id', $row->weekly_basket_id)
                ->whereNull('committed_order_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($twin !== null) {
                $twin->update([
                    'quantity' => (int) $twin->quantity + (int) $row->quantity,
                ]);
                $row->delete();

                continue;
            }

            $row->update(['committed_order_id' => null]);
        }
    }

    private function releaseGiftClaims(Order $order): void
    {
        $rows = CartGiftClaim::query()
            ->where('committed_order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($rows as $row) {
            $twin = CartGiftClaim::query()
                ->where('cart_id', $row->cart_id)
                ->where('cart_gift_rule_id', $row->cart_gift_rule_id)
                ->whereNull('committed_order_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($twin !== null) {
                $row->delete();

                continue;
            }

            $row->update(['committed_order_id' => null]);
        }
    }
}
