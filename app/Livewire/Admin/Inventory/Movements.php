<?php

namespace App\Livewire\Admin\Inventory;

use App\Enums\AdminRole;
use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\LocalStore;
use App\Models\StoreInventory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Movements extends Component
{
    use WithPagination;

    public string $search = '';

    public string $storeFilter = '';

    public string $typeFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', StoreInventory::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStoreFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function exportCsv(): StreamedResponse
    {
        $actor = auth()->user();
        Gate::authorize('viewAny', StoreInventory::class);

        $rows = $this->baseQuery($actor)->orderByDesc('id')->limit(2000)->get();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Timestamp', 'Store', 'SKU', 'Product', 'Type', 'Delta', 'Before', 'After', 'Reason', 'Actor']);

            foreach ($rows as $m) {
                fputcsv($handle, [
                    $m->created_at?->toDateTimeString(),
                    $m->localStore?->store_code,
                    $m->product?->sku,
                    $m->product?->name,
                    $m->movement_type?->label(),
                    $m->quantity_delta,
                    $m->balance_before,
                    $m->balance_after,
                    $m->reason,
                    $m->creator?->name ?? 'System',
                ]);
            }

            fclose($handle);
        }, 'naatibasket-inventory-movements-'.now()->format('Ymd-His').'.csv');
    }

    private function baseQuery(mixed $actor): Builder
    {
        $query = InventoryMovement::query()->with(['localStore', 'product', 'creator']);

        if (! $actor->isSuperAdmin() && ! $actor->hasAnyRole([AdminRole::Admin->value, AdminRole::OrderManager->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;
            if ($assignedStoreId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('local_store_id', $assignedStoreId);
            }
        }

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->whereHas('product', static fn (Builder $p) => $p->where('name', 'like', $term)->orWhere('sku', 'like', $term));
        }

        if ($this->storeFilter !== '') {
            $query->where('local_store_id', (int) $this->storeFilter);
        }

        if ($this->typeFilter !== '') {
            $query->where('movement_type', $this->typeFilter);
        }

        return $query;
    }

    public function render(): View
    {
        $actor = auth()->user();

        return view('livewire.admin.inventory.movements', [
            'movements' => $this->baseQuery($actor)->orderByDesc('id')->paginate(20),
            'stores' => LocalStore::query()->accessibleTo($actor)->orderBy('name')->get(),
            'typeOptions' => InventoryMovementType::options(),
        ])->layout('layouts.admin', [
            'title' => 'Stock Movement Ledger',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => route('admin.inventory.index')],
                ['label' => 'Movements'],
            ],
        ]);
    }
}
