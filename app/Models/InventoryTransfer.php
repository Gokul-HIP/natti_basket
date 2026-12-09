<?php

namespace App\Models;

use App\Enums\AdminRole;
use App\Enums\InventoryTransferStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'transfer_code',
    'from_store_id',
    'to_store_id',
    'status',
    'notes',
    'requested_by',
    'approved_by',
    'approved_at',
    'dispatched_by',
    'dispatched_at',
    'received_by',
    'received_at',
    'rejected_by',
    'rejected_at',
    'rejection_reason',
    'cancelled_by',
    'cancelled_at',
    'cancellation_reason',
])]
class InventoryTransfer extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_store_id' => 'integer',
            'to_store_id' => 'integer',
            'status' => InventoryTransferStatus::class,
            'requested_by' => 'integer',
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
            'dispatched_by' => 'integer',
            'dispatched_at' => 'datetime',
            'received_by' => 'integer',
            'received_at' => 'datetime',
            'rejected_by' => 'integer',
            'rejected_at' => 'datetime',
            'cancelled_by' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    public function fromStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'from_store_id');
    }

    public function toStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'to_store_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryTransferItem::class, 'inventory_transfer_id')->orderBy('product_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(InventoryTransferOperation::class, 'inventory_transfer_id')->orderByDesc('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(InventoryTransferReceipt::class, 'inventory_transfer_id')->orderByDesc('id');
    }

    public function reconciliations(): HasMany
    {
        return $this->hasMany(InventoryTransferReconciliation::class, 'inventory_transfer_id')->orderByDesc('id');
    }

    public function unresolvedInTransitMilli(): int
    {
        return $this->items->sum(static fn (InventoryTransferItem $item): int => $item->unresolvedInTransitMilli());
    }

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        if ($actor->isCustomer() || ! $actor->can('inventory.view')) {
            return $query->whereRaw('1 = 0');
        }

        if ($actor->isSuperAdmin() || $actor->hasAnyRole([AdminRole::Admin->value, AdminRole::OrderManager->value])) {
            return $query;
        }

        if ($actor->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            if ($assignedStoreId === null) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where(static function (Builder $sub) use ($assignedStoreId): void {
                $sub->where('inventory_transfers.from_store_id', $assignedStoreId)
                    ->orWhere('inventory_transfers.to_store_id', $assignedStoreId);
            });
        }

        return $query->whereRaw('1 = 0');
    }
}
