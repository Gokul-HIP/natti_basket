<?php

namespace App\Livewire\Admin\Inventory;

use App\Enums\InventoryMovementType;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Services\InventoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class StoreShow extends Component
{
    use WithPagination;

    public LocalStore $store;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $product_id = '';

    public string $movement_type = 'stock_in';

    public string $quantity = '';

    public string $reason = '';

    public string $low_stock_threshold = '';

    public function mount(LocalStore $store): void
    {
        Gate::authorize('viewStore', [StoreInventory::class, $store]);
        $this->store = $store;
    }

    public function adjust(InventoryService $service): void
    {
        $this->resetValidation();
        $product = Product::query()->find((int) $this->product_id);
        if ($product === null) {
            $this->addError('product_id', 'Select a valid product.');

            return;
        }

        try {
            $service->adjustStock(
                actor: auth()->user(),
                store: $this->store,
                product: $product,
                movementTypeValue: $this->movement_type,
                quantityInput: $this->quantity,
                reason: $this->reason,
                thresholdInput: $this->low_stock_threshold !== '' ? $this->low_stock_threshold : null,
            );

            $this->quantity = '';
            $this->reason = '';
            $this->dispatch('naati-toast', type: 'success', title: 'Stock Updated', message: "{$product->name} updated at {$this->store->name}.");
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0] ?? 'Validation failed.');
            }
        }
    }

    public function render(): View
    {
        $query = StoreInventory::query()
            ->where('local_store_id', $this->store->id)
            ->with(['product.category']);

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->whereHas('product', static fn ($p) => $p->where('name', 'like', $term)->orWhere('sku', 'like', $term));
        }

        if ($this->statusFilter === 'low_stock') {
            $query->lowStock();
        } elseif ($this->statusFilter === 'out_of_stock') {
            $query->outOfStock();
        }

        return view('livewire.admin.inventory.store-show', [
            'inventories' => $query->orderByDesc('updated_at')->paginate(15),
            'products' => Product::query()->active()->orderBy('name')->get(),
            'canAdjust' => Gate::allows('adjustStore', [StoreInventory::class, $this->store]),
            'movementOptions' => [
                InventoryMovementType::StockIn->value => 'Stock In (+)',
                InventoryMovementType::ManualDeduction->value => 'Stock Out (-)',
            ],
        ])->layout('layouts.admin', [
            'title' => "Inventory — {$this->store->name}",
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => route('admin.inventory.index')],
                ['label' => $this->store->store_code],
            ],
        ]);
    }
}
