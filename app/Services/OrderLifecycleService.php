<?php

namespace App\Services;

use App\Enums\InventoryReservationStatus;
use App\Enums\OrderReservationStatus;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;

class OrderLifecycleService
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function recordTransition(
        Order $order,
        string $dimension,
        ?string $fromStatus,
        string $toStatus,
        ?User $actor = null,
        ?string $reason = null,
        ?array $metadata = null,
    ): void {
        if ($fromStatus === $toStatus) {
            return;
        }

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'dimension' => $dimension,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'metadata' => $metadata,
            'actor_user_id' => $actor?->id,
        ]);
    }

    public function deriveReservationStatus(Order $order): OrderReservationStatus
    {
        $baseQuery = InventoryReservation::query()
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id);

        if ($order->assigned_store_id !== null) {
            $storeStatuses = (clone $baseQuery)
                ->where('local_store_id', $order->assigned_store_id)
                ->pluck('status');

            if ($storeStatuses->isNotEmpty()) {
                $statuses = $storeStatuses
                    ->map(fn ($status): string => $status instanceof InventoryReservationStatus ? $status->value : (string) $status)
                    ->unique()
                    ->values();
            } else {
                $statuses = $baseQuery
                    ->pluck('status')
                    ->map(fn ($status): string => $status instanceof InventoryReservationStatus ? $status->value : (string) $status)
                    ->unique()
                    ->values();
            }
        } else {
            $statuses = $baseQuery
                ->pluck('status')
                ->map(fn ($status): string => $status instanceof InventoryReservationStatus ? $status->value : (string) $status)
                ->unique()
                ->values();
        }

        if ($statuses->isEmpty()) {
            return OrderReservationStatus::Unreserved;
        }

        // Historical released rows must not downgrade an order that currently has active reservations.
        if ($statuses->contains(InventoryReservationStatus::Active->value)
            && ! $statuses->contains(InventoryReservationStatus::Consumed->value)) {
            return OrderReservationStatus::Reserved;
        }

        if ($statuses->count() === 1) {
            return match ($statuses->first()) {
                InventoryReservationStatus::Active->value => OrderReservationStatus::Reserved,
                InventoryReservationStatus::Consumed->value => OrderReservationStatus::Consumed,
                InventoryReservationStatus::Released->value => OrderReservationStatus::Released,
                default => OrderReservationStatus::Unreserved,
            };
        }

        return OrderReservationStatus::PartiallyResolved;
    }

    public function syncReservationStatus(Order $order, ?User $actor = null, ?string $reason = null): OrderReservationStatus
    {
        $previous = $order->reservation_status?->value;
        $derived = $this->deriveReservationStatus($order);

        if ($previous !== $derived->value) {
            $order->update([
                'reservation_status' => $derived,
                'updated_by' => $actor?->id,
            ]);

            $this->recordTransition(
                order: $order,
                dimension: 'reservation',
                fromStatus: $previous,
                toStatus: $derived->value,
                actor: $actor,
                reason: $reason,
            );
        }

        return $derived;
    }
}
