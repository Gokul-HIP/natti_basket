<?php

namespace App\Livewire\Admin\Cashback;

use App\Enums\ProductCashbackType;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\WalletTransaction;
use App\Services\CashbackSettings;
use App\Services\CatalogueMediaService;
use App\Services\CategoryService;
use App\Services\OrderCashbackService;
use App\Services\ReferralService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public bool $cashbackEnabled = true;

    public string $minimumOrderRupees = '0';

    public string $search = '';

    public string $categoryFilter = '';

    /** all | set | not_set */
    public string $cashbackFilter = 'all';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('cashback.view'), 403);

        $this->loadSettings();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCashbackFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->categoryFilter = '';
        $this->cashbackFilter = 'all';
        $this->resetPage();
    }

    /**
     * Open the settings popup with the saved values, so a cancelled edit never shows up again.
     */
    public function openSettings(): void
    {
        abort_unless(auth()->user()->can('cashback.manage'), 403);

        $this->resetErrorBag();
        $this->loadSettings();
        $this->dispatch('open-modal', 'cashback-settings-modal');
    }

    public function saveSettings(CashbackSettings $settings): void
    {
        abort_unless(auth()->user()->can('cashback.manage'), 403);

        $validated = $this->validate([
            'cashbackEnabled' => ['boolean'],
            'minimumOrderRupees' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ], [
            'minimumOrderRupees.required' => 'Enter the minimum order amount (0 means no minimum).',
            'minimumOrderRupees.min' => 'The minimum order amount cannot be negative.',
        ]);

        $settings->update(auth()->user(), (bool) $validated['cashbackEnabled'], (int) round(((float) $validated['minimumOrderRupees']) * 100));
        $this->loadSettings();

        $this->dispatch('close-modal', 'cashback-settings-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Cashback Settings Saved', message: 'The cashback settings were updated.');
    }

    public function render(CatalogueMediaService $media, CategoryService $categoryService, OrderCashbackService $cashback): View
    {
        return view('livewire.admin.cashback.index', [
            'products' => $this->productQuery($categoryService)->paginate(10),
            'categoryOptions' => $categoryService->activeHierarchyOptions(),
            'totals' => $cashback->ledgerTotals(),
            'statusLine' => $this->statusLine(),
            'canManage' => auth()->user()->can('cashback.manage'),
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => 'Cashback',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Promotions'],
                ['label' => 'Cashback'],
            ],
        ]);
    }

    /**
     * The saved settings in one line, shown to everyone who can view the page.
     */
    private function statusLine(): string
    {
        if (! CashbackSettings::enabled()) {
            return 'Cashback: Off';
        }

        $minimum = CashbackSettings::minimumOrderPaise();

        return 'Cashback: On · '.($minimum > 0 ? 'Minimum '.ReferralService::formatRupees($minimum) : 'No minimum');
    }

    private function loadSettings(): void
    {
        $this->cashbackEnabled = CashbackSettings::enabled();
        $minimum = CashbackSettings::minimumOrderPaise();
        $this->minimumOrderRupees = $minimum % 100 === 0 ? (string) intdiv($minimum, 100) : number_format($minimum / 100, 2, '.', '');
    }

    private function productQuery(CategoryService $categoryService): Builder
    {
        $categoryIds = $this->categoryFilter !== ''
            ? $categoryService->descendantIdsInclusive((int) $this->categoryFilter, activeOnly: true)
            : [];

        $creditedOrder = WalletTransaction::query()
            ->selectRaw('1')
            ->whereRaw("wallet_transactions.idempotency_key = CONCAT('cashback-order-', order_items.order_id)");

        $itemStats = fn (string $expression) => OrderItem::query()
            ->selectRaw($expression)
            ->whereColumn('order_items.product_id', 'products.id');

        return Product::query()
            ->select('products.*')
            ->selectSub(
                $itemStats('COUNT(DISTINCT order_items.order_id)')->where('order_items.cashback_paise', '>', 0),
                'cashback_orders_count',
            )
            ->selectSub(
                $itemStats('COALESCE(SUM(order_items.cashback_paise), 0)')->whereExists($creditedOrder),
                'cashback_credited_paise',
            )
            ->selectSub(
                $itemStats('COALESCE(SUM(order_items.cashback_reversed_paise), 0)')->whereExists($creditedOrder),
                'cashback_reversed_paise_total',
            )
            ->with(['category:id,name', 'primaryImage'])
            ->when($this->categoryFilter !== '', fn (Builder $query): Builder => $query->whereIn('products.category_id', $categoryIds))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function (Builder $sub) use ($term): void {
                    $sub->where('products.name', 'like', $term)
                        ->orWhere('products.sku', 'like', $term);
                });
            })
            ->when($this->cashbackFilter === 'set', fn (Builder $query): Builder => $this->withCashbackSet($query))
            ->when($this->cashbackFilter === 'not_set', fn (Builder $query): Builder => $query->whereNot(fn (Builder $inner): Builder => $this->withCashbackSet($inner)))
            ->orderBy('products.name');
    }

    private function withCashbackSet(Builder $query): Builder
    {
        return $query
            ->whereIn('products.cashback_type', [ProductCashbackType::Percent->value, ProductCashbackType::Fixed->value])
            ->where('products.cashback_value', '>', 0);
    }
}
