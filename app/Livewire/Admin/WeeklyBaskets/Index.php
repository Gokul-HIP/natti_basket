<?php

namespace App\Livewire\Admin\WeeklyBaskets;

use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\WeeklyBasket;
use App\Services\WeeklyBasketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public ?int $editingBasketId = null;

    public string $name = '';

    public string $description = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public bool $isActive = true;

    public string $displayOrder = '0';

    public string $mrpRupees = '';

    public string $sellingRupees = '';

    public bool $pricesManual = false;

    public int $calculatedMrpPaise = 0;

    public int $calculatedSellingPaise = 0;

    public string $addProductId = '';

    public string $addPackageId = '';

    public string $addQuantity = '1';

    /**
     * @var list<array{
     *     product_id: int,
     *     product_package_id: int,
     *     quantity: int,
     *     display_order: int,
     *     product_name: string,
     *     package_label: string,
     *     selling_paise: int,
     *     mrp_paise: int
     * }>
     */
    public array $selectedItems = [];

    public function mount(): void
    {
        Gate::authorize('weekly-baskets.manage');
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDays(7)->format('Y-m-d\TH:i');
    }

    public function startCreate(): void
    {
        Gate::authorize('weekly-baskets.manage');
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'weekly-basket-form-modal');
    }

    public function startEdit(int $basketId): void
    {
        Gate::authorize('weekly-baskets.manage');

        $basket = WeeklyBasket::query()
            ->with(['items.product', 'items.package'])
            ->findOrFail($basketId);

        $this->resetValidation();
        $this->editingBasketId = $basket->id;
        $this->name = (string) $basket->name;
        $this->description = (string) ($basket->description ?? '');
        $this->startsAt = $basket->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i');
        $this->endsAt = $basket->ends_at?->format('Y-m-d\TH:i') ?? now()->addDays(7)->format('Y-m-d\TH:i');
        $this->isActive = (bool) $basket->is_active;
        $this->displayOrder = (string) $basket->display_order;
        $this->pricesManual = (bool) $basket->prices_manual;
        $this->calculatedMrpPaise = (int) $basket->calculated_mrp_paise;
        $this->calculatedSellingPaise = (int) $basket->calculated_selling_paise;
        $this->mrpRupees = number_format(((int) $basket->mrp_paise) / 100, 2, '.', '');
        $this->sellingRupees = number_format(((int) $basket->selling_price_paise) / 100, 2, '.', '');
        $this->addProductId = '';
        $this->addPackageId = '';
        $this->addQuantity = '1';

        $this->selectedItems = $basket->items
            ->map(function ($item): array {
                return [
                    'product_id' => (int) $item->product_id,
                    'product_package_id' => (int) $item->product_package_id,
                    'quantity' => (int) $item->quantity,
                    'display_order' => (int) $item->display_order,
                    'product_name' => (string) ($item->product?->name ?? '#'.$item->product_id),
                    'package_label' => (string) ($item->package?->label() ?? '—'),
                    'selling_paise' => (int) ($item->package?->selling_price_paise ?? 0),
                    'mrp_paise' => (int) ($item->package?->actual_price_paise ?? 0),
                ];
            })
            ->values()
            ->all();

        $this->recalculateFromItems(preserveManualFinal: true);
        $this->dispatch('open-modal', name: 'weekly-basket-form-modal');
    }

    public function updatedAddProductId(): void
    {
        $this->addPackageId = '';
        $default = ProductPackage::query()
            ->where('product_id', (int) $this->addProductId)
            ->where('is_default', true)
            ->first()
            ?? ProductPackage::query()
                ->where('product_id', (int) $this->addProductId)
                ->orderBy('display_order')
                ->first();

        if ($default !== null) {
            $this->addPackageId = (string) $default->id;
        }
    }

    public function addSelectedItem(): void
    {
        Gate::authorize('weekly-baskets.manage');

        $this->validate([
            'addProductId' => ['required', 'integer'],
            'addPackageId' => ['required', 'integer'],
            'addQuantity' => ['required', 'integer', 'min:1'],
        ]);

        $productId = (int) $this->addProductId;
        $packageId = (int) $this->addPackageId;
        $quantity = (int) $this->addQuantity;

        foreach ($this->selectedItems as $row) {
            if ((int) $row['product_id'] === $productId && (int) $row['product_package_id'] === $packageId) {
                $this->addError('addPackageId', 'That product/package is already in the basket.');

                return;
            }
        }

        $product = Product::query()->whereKey($productId)->first();
        $package = ProductPackage::query()
            ->whereKey($packageId)
            ->where('product_id', $productId)
            ->first();

        if ($product === null || $package === null) {
            $this->addError('addPackageId', 'Choose a valid product package.');

            return;
        }

        $this->selectedItems[] = [
            'product_id' => $productId,
            'product_package_id' => $packageId,
            'quantity' => $quantity,
            'display_order' => count($this->selectedItems),
            'product_name' => $product->name,
            'package_label' => $package->label(),
            'selling_paise' => (int) $package->selling_price_paise,
            'mrp_paise' => (int) $package->actual_price_paise,
        ];

        $this->addProductId = '';
        $this->addPackageId = '';
        $this->addQuantity = '1';
        $this->recalculateFromItems(preserveManualFinal: $this->pricesManual);
        $this->resetErrorBag('selectedItems');
    }

    public function removeSelectedItem(int $index): void
    {
        Gate::authorize('weekly-baskets.manage');

        if (! isset($this->selectedItems[$index])) {
            return;
        }

        unset($this->selectedItems[$index]);
        $this->selectedItems = array_values($this->selectedItems);
        foreach ($this->selectedItems as $i => $row) {
            $this->selectedItems[$i]['display_order'] = $i;
        }
        $this->recalculateFromItems(preserveManualFinal: $this->pricesManual);
    }

    public function updatedSelectedItems(): void
    {
        foreach ($this->selectedItems as $index => $row) {
            $qty = max(1, (int) ($row['quantity'] ?? 1));
            $this->selectedItems[$index]['quantity'] = $qty;
        }
        $this->recalculateFromItems(preserveManualFinal: $this->pricesManual);
    }

    public function updatedMrpRupees(): void
    {
        $this->pricesManual = true;
    }

    public function updatedSellingRupees(): void
    {
        $this->pricesManual = true;
    }

    public function resetPricesToCalculated(): void
    {
        Gate::authorize('weekly-baskets.manage');
        $this->pricesManual = false;
        $this->recalculateFromItems(preserveManualFinal: false);
    }

    public function saveBasket(WeeklyBasketService $baskets): void
    {
        Gate::authorize('weekly-baskets.manage');

        $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'mrpRupees' => ['required', 'numeric', 'min:0'],
            'sellingRupees' => ['required', 'numeric', 'min:0'],
            'selectedItems' => ['required', 'array', 'min:1'],
        ]);

        $payload = [
            'name' => $this->name,
            'description' => $this->description !== '' ? $this->description : null,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'is_active' => $this->isActive,
            'display_order' => (int) $this->displayOrder,
            'mrp_paise' => (int) round(((float) $this->mrpRupees) * 100),
            'selling_price_paise' => (int) round(((float) $this->sellingRupees) * 100),
            'prices_manual' => $this->pricesManual,
            'items' => array_map(static fn (array $row): array => [
                'product_id' => (int) $row['product_id'],
                'product_package_id' => (int) $row['product_package_id'],
                'quantity' => (int) $row['quantity'],
                'display_order' => (int) $row['display_order'],
            ], $this->selectedItems),
        ];

        try {
            if ($this->editingBasketId !== null) {
                $basket = WeeklyBasket::query()->findOrFail($this->editingBasketId);
                $baskets->updateBasket(auth()->user(), $basket, $payload);
                $toast = 'Weekly basket updated';
            } else {
                $baskets->createBasket(auth()->user(), $payload);
                $toast = 'Weekly basket created';
            }
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'weekly-basket-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: $toast, message: 'Basket configuration saved.');
    }

    public function toggleActive(int $basketId, WeeklyBasketService $baskets): void
    {
        Gate::authorize('weekly-baskets.manage');
        $basket = WeeklyBasket::query()->findOrFail($basketId);
        $baskets->updateBasket(auth()->user(), $basket, ['is_active' => ! $basket->is_active]);
        $this->dispatch('naati-toast', type: 'success', title: 'Status updated', message: 'Basket active flag changed.');
    }

    public function deleteBasket(int $basketId, WeeklyBasketService $baskets): void
    {
        Gate::authorize('weekly-baskets.manage');
        $basket = WeeklyBasket::query()->findOrFail($basketId);

        try {
            $baskets->deleteBasket(auth()->user(), $basket);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to delete basket.';
            $this->dispatch('naati-toast', type: 'error', title: 'Delete blocked', message: (string) $message);

            return;
        }

        $this->dispatch('naati-toast', type: 'info', title: 'Basket deleted', message: 'Weekly basket removed.');
    }

    public function render(WeeklyBasketService $baskets): View
    {
        $now = now();
        $rows = WeeklyBasket::query()
            ->withCount('items')
            ->withCount('cartLines')
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate(15);

        $products = Product::query()
            ->publishable()
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name']);

        $packages = $this->addProductId !== ''
            ? ProductPackage::query()
                ->where('product_id', (int) $this->addProductId)
                ->orderBy('display_order')
                ->orderBy('id')
                ->get()
            : collect();

        return view('livewire.admin.weekly-baskets.index', [
            'baskets' => $rows,
            'products' => $products,
            'packages' => $packages,
            'now' => $now,
            'calculatedMrpPaise' => $this->calculatedMrpPaise,
            'calculatedSellingPaise' => $this->calculatedSellingPaise,
        ])->layout('layouts.admin', [
            'title' => 'Weekly Vegetable Baskets',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Weekly Vegetable Baskets'],
            ],
        ]);
    }

    private function recalculateFromItems(bool $preserveManualFinal): void
    {
        $mrp = 0;
        $sell = 0;
        foreach ($this->selectedItems as $row) {
            $qty = max(1, (int) ($row['quantity'] ?? 1));
            $mrp += ((int) ($row['mrp_paise'] ?? 0)) * $qty;
            $sell += ((int) ($row['selling_paise'] ?? 0)) * $qty;
        }

        $this->calculatedMrpPaise = $mrp;
        $this->calculatedSellingPaise = $sell;

        if (! $preserveManualFinal || ! $this->pricesManual) {
            $this->pricesManual = false;
            $this->mrpRupees = number_format($mrp / 100, 2, '.', '');
            $this->sellingRupees = number_format($sell / 100, 2, '.', '');
        }
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingBasketId',
            'name',
            'description',
            'mrpRupees',
            'sellingRupees',
            'addProductId',
            'addPackageId',
            'selectedItems',
        ]);
        $this->isActive = true;
        $this->displayOrder = '0';
        $this->pricesManual = false;
        $this->calculatedMrpPaise = 0;
        $this->calculatedSellingPaise = 0;
        $this->addQuantity = '1';
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDays(7)->format('Y-m-d\TH:i');
    }
}
