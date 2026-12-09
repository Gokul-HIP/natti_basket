<?php

namespace App\Livewire\Admin\Inventory;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryTransferStatus;
use App\Models\Category;
use App\Models\InventoryTransfer;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Services\InventoryService;
use App\Support\QuantityScale;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Index extends Component
{
    use WithPagination;

    /**
     * @var list<string>
     */
    public const REASON_PRESETS = [
        'Opening Stock',
        'Supplier Delivery',
        'Physical Stock Correction',
        'Internal Usage',
        'Wastage',
        'Damaged Products',
        'Other',
    ];

    public string $search = '';

    public string $storeFilter = '';

    public string $categoryFilter = '';

    public string $statusFilter = 'all';

    public bool $showAdjustModal = false;

    public string $adjust_store_id = '';

    public string $adjust_product_id = '';

    public string $adjust_movement_type = 'stock_in';

    public string $adjust_quantity = '';

    public string $adjust_reason_preset = '';

    public string $adjust_notes = '';

    public string $adjust_threshold = '';

    public string $original_threshold = '';

    public string $currentThresholdDisplay = 'Not configured';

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

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedAdjustStoreId(): void
    {
        $this->syncCurrentThreshold();
    }

    public function updatedAdjustProductId(): void
    {
        $this->syncCurrentThreshold();
    }

    public function openAdjustModal(?int $storeId = null, ?int $productId = null): void
    {
        $actor = auth()->user();
        $defaultStoreId = $storeId ?? $actor->staffProfile?->assigned_store_id ?? LocalStore::query()->active()->value('id');

        $this->adjust_store_id = $defaultStoreId ? (string) $defaultStoreId : '';
        $this->adjust_product_id = $productId ? (string) $productId : '';
        $this->adjust_movement_type = InventoryMovementType::StockIn->value;
        $this->adjust_quantity = '';
        $this->adjust_reason_preset = '';
        $this->adjust_notes = '';
        $this->syncCurrentThreshold();
        $this->resetValidation();
        $this->showAdjustModal = true;
    }

    private function syncCurrentThreshold(): void
    {
        $storeId = (int) $this->adjust_store_id;
        $productId = (int) $this->adjust_product_id;

        if ($storeId <= 0 || $productId <= 0) {
            $this->adjust_threshold = '';
            $this->original_threshold = '';
            $this->currentThresholdDisplay = 'Select store & product';

            return;
        }

        $inventory = StoreInventory::query()
            ->with('product')
            ->where('local_store_id', $storeId)
            ->where('product_id', $productId)
            ->first();

        if ($inventory === null || $inventory->low_stock_threshold === null) {
            $this->adjust_threshold = '';
            $this->original_threshold = '';
            $this->currentThresholdDisplay = 'Not configured';

            return;
        }

        $formatted = QuantityScale::formatDisplay(
            QuantityScale::fromDb($inventory->low_stock_threshold),
            $inventory->product?->unit_of_measure,
        );
        $unitLabel = $inventory->product?->unit_of_measure?->shortLabel() ?? '';

        $this->adjust_threshold = $formatted;
        $this->original_threshold = $formatted;
        $this->currentThresholdDisplay = trim("{$formatted} {$unitLabel}");
    }

    public function saveAdjustment(InventoryService $service): void
    {
        $this->resetValidation();

        $store = LocalStore::query()->find((int) $this->adjust_store_id);
        $product = Product::query()->find((int) $this->adjust_product_id);

        if ($store === null) {
            $this->addError('adjust_store_id', 'Select a valid store.');

            return;
        }

        if ($product === null) {
            $this->addError('adjust_product_id', 'Select a valid product.');

            return;
        }

        $hasQuantity = trim($this->adjust_quantity) !== '';
        $thresholdChanged = trim($this->adjust_threshold) !== trim($this->original_threshold);

        if (! $hasQuantity && ! $thresholdChanged) {
            $this->addError('adjust_quantity', 'Enter a stock quantity or update the low-stock threshold.');

            return;
        }

        try {
            if ($hasQuantity) {
                if (! in_array($this->adjust_movement_type, [InventoryMovementType::StockIn->value, InventoryMovementType::ManualDeduction->value], true)) {
                    $this->addError('adjust_movement_type', 'Select Stock In (+) or Stock Out (-).');

                    return;
                }

                $preset = trim($this->adjust_reason_preset);
                if ($preset === '' || ! in_array($preset, self::REASON_PRESETS, true)) {
                    $this->addError('adjust_reason_preset', 'Select a reason for the stock movement.');

                    return;
                }

                $notes = trim($this->adjust_notes);
                if ($preset === 'Other' && $notes === '') {
                    $this->addError('adjust_notes', 'Please provide explanatory notes when selecting Other.');

                    return;
                }

                $reason = $preset === 'Other'
                    ? "Other: {$notes}"
                    : ($notes !== '' ? "{$preset} — {$notes}" : $preset);

                $service->adjustStock(
                    actor: auth()->user(),
                    store: $store,
                    product: $product,
                    movementTypeValue: $this->adjust_movement_type,
                    quantityInput: $this->adjust_quantity,
                    reason: $reason,
                );
            }

            if ($thresholdChanged) {
                $service->updateThresholdForStoreProduct(
                    actor: auth()->user(),
                    store: $store,
                    product: $product,
                    thresholdInput: trim($this->adjust_threshold) !== '' ? $this->adjust_threshold : null,
                );
            }

            $this->showAdjustModal = false;
            $message = $hasQuantity
                ? "{$product->name} stock updated at {$store->name}."
                : "{$product->name} low-stock threshold updated at {$store->name}.";
            $this->dispatch('naati-toast', type: 'success', title: 'Inventory Updated', message: $message);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $mapped = match ($field) {
                    'movement_type' => 'adjust_movement_type',
                    'quantity' => 'adjust_quantity',
                    'reason' => 'adjust_reason_preset',
                    'low_stock_threshold' => 'adjust_threshold',
                    default => $field,
                };
                $this->addError($mapped, $messages[0] ?? 'Validation failed.');
            }
        }
    }

    public function exportCsv(): StreamedResponse
    {
        $actor = auth()->user();
        Gate::authorize('viewAny', StoreInventory::class);

        $rows = $this->baseQuery($actor)->orderBy('local_store_id')->orderBy('product_id')->get();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Store Code', 'Store Name', 'SKU', 'Product', 'Pack Unit', 'On Hand', 'Reserved', 'Available', 'Low Stock Threshold', 'Status']);

            foreach ($rows as $inv) {
                fputcsv($handle, [
                    $inv->localStore?->store_code,
                    $inv->localStore?->name,
                    $inv->product?->sku,
                    $inv->product?->name,
                    $inv->product ? QuantityScale::formatDisplay(QuantityScale::fromDb($inv->product->unit_quantity), $inv->product->unit_of_measure).' '.$inv->product->unit_of_measure->shortLabel() : '',
                    $inv->quantity_on_hand,
                    $inv->reserved_quantity,
                    $inv->availableQuantity(),
                    $inv->low_stock_threshold ?? '',
                    $inv->stockStatusLabel(),
                ]);
            }

            fclose($handle);
        }, 'naatibasket-inventory-'.now()->format('Ymd-His').'.csv');
    }

    private function baseQuery(mixed $actor): Builder
    {
        $query = StoreInventory::query()
            ->visibleTo($actor)
            ->with(['localStore', 'product.category']);

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->whereHas('product', static function (Builder $p) use ($term): void {
                $p->where('name', 'like', $term)->orWhere('sku', 'like', $term);
            });
        }

        if ($this->storeFilter !== '') {
            $query->where('local_store_id', (int) $this->storeFilter);
        }

        if ($this->categoryFilter !== '') {
            $query->whereHas('product', fn (Builder $p): Builder => $p->where('category_id', (int) $this->categoryFilter));
        }

        if ($this->statusFilter === 'low_stock') {
            $query->lowStock();
        } elseif ($this->statusFilter === 'out_of_stock') {
            $query->outOfStock();
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('store_inventories.is_active', false);
        }

        return $query;
    }

    public function render(): View
    {
        $actor = auth()->user();

        $inventories = $this->baseQuery($actor)
            ->orderBy('local_store_id')
            ->orderBy('id', 'desc')
            ->paginate(15);

        $baseScope = StoreInventory::query()->visibleTo($actor);
        $totalSkus = (clone $baseScope)->count();
        $lowStockCount = (clone $baseScope)->lowStock()->count();
        $outOfStockCount = (clone $baseScope)->outOfStock()->count();
        $pendingTransfersCount = InventoryTransfer::query()
            ->visibleTo($actor)
            ->whereIn('status', [
                InventoryTransferStatus::Pending->value,
                InventoryTransferStatus::PartiallyReceived->value,
            ])
            ->count();

        $stores = LocalStore::query()->accessibleTo($actor)->orderBy('name')->get();
        $categories = Category::query()->orderBy('name')->get();
        $products = Product::query()->active()->orderBy('name')->get();

        $movementOptions = [
            InventoryMovementType::StockIn->value => 'Stock In (+)',
            InventoryMovementType::ManualDeduction->value => 'Stock Out (-)',
        ];

        return view('livewire.admin.inventory.index', [
            'inventories' => $inventories,
            'totalSkus' => $totalSkus,
            'lowStockCount' => $lowStockCount,
            'outOfStockCount' => $outOfStockCount,
            'pendingTransfersCount' => $pendingTransfersCount,
            'stores' => $stores,
            'categories' => $categories,
            'products' => $products,
            'movementOptions' => $movementOptions,
            'reasonPresets' => self::REASON_PRESETS,
            'canAdjustAny' => $actor->isSuperAdmin() || $actor->can('inventory.adjust'),
        ])->layout('layouts.admin', [
            'title' => 'Inventory Management',
            'breadcrumbs' => [
                ['label' => 'Catalogue & Inventory'],
                ['label' => 'Inventory'],
            ],
        ]);
    }
}
