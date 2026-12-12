<?php

namespace App\Livewire\Admin\Deals;

use App\Models\DealCampaign;
use App\Models\Product;
use App\Services\DealCampaignService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public ?int $editingCampaignId = null;

    public ?int $inspectingCampaignId = null;

    public string $title = '';

    public string $startsAt = '';

    public string $endsAt = '';

    /**
     * Legacy single-product fields kept so existing Phase 10 Livewire tests keep working.
     */
    public string $productId = '';

    public string $dealPriceRupees = '';

    public bool $isActive = true;

    public string $productSearch = '';

    public string $bulkPercentOff = '';

    /**
     * @var list<array{
     *     product_id: int,
     *     name: string,
     *     sku: string,
     *     unit_label: string,
     *     catalogue_paise: int,
     *     deal_price_rupees: string
     * }>
     */
    public array $selectedProducts = [];

    public function mount(): void
    {
        Gate::authorize('deals.view');
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDay()->format('Y-m-d\TH:i');
    }

    public function startCreate(): void
    {
        Gate::authorize('deals.manage');
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'deal-campaign-form-modal');
    }

    public function startEdit(int $campaignId): void
    {
        Gate::authorize('deals.manage');

        $campaign = DealCampaign::query()
            ->with(['products' => fn ($q) => $q->where('is_active', true)->with('product')->orderBy('display_order')->orderBy('id')])
            ->findOrFail($campaignId);

        $this->resetValidation();
        $this->editingCampaignId = $campaign->id;
        $this->inspectingCampaignId = null;
        $this->title = $campaign->title;
        $this->startsAt = $campaign->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i');
        $this->endsAt = $campaign->ends_at?->format('Y-m-d\TH:i') ?? now()->addDay()->format('Y-m-d\TH:i');
        $this->isActive = (bool) $campaign->is_active;
        $this->productSearch = '';
        $this->bulkPercentOff = '';

        $this->selectedProducts = $campaign->products
            ->filter(fn ($row) => $row->product !== null)
            ->values()
            ->map(fn ($row): array => $this->selectedProductRow(
                $row->product,
                number_format($row->deal_price_paise / 100, 2, '.', ''),
            ))
            ->all();

        $first = $this->selectedProducts[0] ?? null;
        $this->productId = $first !== null ? (string) $first['product_id'] : '';
        $this->dealPriceRupees = $first['deal_price_rupees'] ?? '';

        $this->dispatch('open-modal', name: 'deal-campaign-form-modal');
    }

    public function inspectProducts(int $campaignId): void
    {
        Gate::authorize('deals.view');
        DealCampaign::query()->findOrFail($campaignId);
        $this->inspectingCampaignId = $campaignId;
        $this->dispatch('open-modal', name: 'deal-campaign-products-modal');
    }

    public function clearInspect(): void
    {
        $this->inspectingCampaignId = null;
        $this->dispatch('close-modal', name: 'deal-campaign-products-modal');
    }

    public function addProduct(int $productId): void
    {
        Gate::authorize('deals.manage');

        foreach ($this->selectedProducts as $row) {
            if ((int) $row['product_id'] === $productId) {
                return;
            }
        }

        $product = Product::query()->whereKey($productId)->where('is_active', true)->firstOrFail();
        $this->selectedProducts[] = $this->selectedProductRow($product, '');
        $this->syncLegacyFieldsFromSelection();
        $this->resetErrorBag('selectedProducts');
        $this->resetErrorBag('productId');
        $this->productSearch = '';
    }

    public function removeProduct(int $productId): void
    {
        Gate::authorize('deals.manage');

        $this->selectedProducts = array_values(array_filter(
            $this->selectedProducts,
            fn (array $row): bool => (int) $row['product_id'] !== $productId,
        ));
        $this->syncLegacyFieldsFromSelection();
    }

    public function applyPercentOffToAll(): void
    {
        Gate::authorize('deals.manage');

        $this->validate([
            'bulkPercentOff' => ['required', 'numeric', 'min:0.01', 'max:99.99'],
        ]);

        $percent = (float) $this->bulkPercentOff;

        foreach ($this->selectedProducts as $index => $row) {
            $catalogue = (int) $row['catalogue_paise'];
            $dealPaise = (int) round($catalogue * (1 - ($percent / 100)), mode: PHP_ROUND_HALF_UP);
            $dealPaise = max(1, min($dealPaise, $catalogue - 1));
            $this->selectedProducts[$index]['deal_price_rupees'] = number_format($dealPaise / 100, 2, '.', '');
        }

        $this->syncLegacyFieldsFromSelection();
    }

    public function saveCampaign(DealCampaignService $service): void
    {
        Gate::authorize('deals.manage');

        $this->hydrateSelectedProductsFromLegacy();

        if ($this->selectedProducts === []) {
            $this->validate([
                'title' => ['required', 'string', 'max:180'],
                'startsAt' => ['required', 'date'],
                'endsAt' => ['required', 'date', 'after:startsAt'],
                'productId' => ['required', 'integer', 'exists:products,id'],
                'dealPriceRupees' => ['required', 'numeric', 'min:0.01'],
            ]);
        } else {
            $this->validate([
                'title' => ['required', 'string', 'max:180'],
                'startsAt' => ['required', 'date'],
                'endsAt' => ['required', 'date', 'after:startsAt'],
                'selectedProducts' => ['required', 'array', 'min:1'],
                'selectedProducts.*.product_id' => ['required', 'integer', 'exists:products,id'],
                'selectedProducts.*.deal_price_rupees' => ['required', 'numeric', 'min:0.01'],
            ]);
        }

        $productsPayload = [];
        foreach ($this->selectedProducts as $index => $row) {
            $productsPayload[] = [
                'product_id' => (int) $row['product_id'],
                'deal_price_paise' => (int) round(((float) $row['deal_price_rupees']) * 100, mode: PHP_ROUND_HALF_UP),
                'display_order' => $index,
            ];
        }

        $payload = [
            'title' => $this->title,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'is_active' => $this->isActive,
            'products' => $productsPayload,
        ];

        try {
            if ($this->editingCampaignId !== null) {
                $campaign = DealCampaign::query()->findOrFail($this->editingCampaignId);
                $service->updateCampaign(auth()->user(), $campaign, $payload);
                $toast = 'Deal updated';
            } else {
                $service->createCampaign(auth()->user(), $payload);
                $toast = 'Deal created';
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($this->mapServiceErrorField($field), $message);
                }
            }

            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Deal not saved',
                message: collect($e->errors())->flatten()->first() ?? 'Unable to save deal campaign.',
            );

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'deal-campaign-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: $toast, message: 'Deal campaign saved.');
    }

    public function toggleActive(int $campaignId, DealCampaignService $service): void
    {
        Gate::authorize('deals.manage');

        $campaign = DealCampaign::query()->findOrFail($campaignId);

        try {
            $service->updateCampaign(auth()->user(), $campaign, [
                'is_active' => ! $campaign->is_active,
            ]);
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Update failed', message: collect($e->errors())->flatten()->first() ?? 'Unable to update deal.');

            return;
        }

        $this->dispatch('naati-toast', type: 'success', title: 'Deal status updated', message: 'Active flag changed.');
    }

    public function render(): View
    {
        $campaigns = DealCampaign::query()
            ->withCount(['products as products_count' => fn ($q) => $q->where('is_active', true)])
            ->with(['products' => fn ($q) => $q->where('is_active', true)->with('product:id,name,sku')->orderBy('display_order')->orderBy('id')])
            ->orderByDesc('id')
            ->paginate(15);

        $inspectedProducts = collect();
        if ($this->inspectingCampaignId !== null) {
            $inspectedProducts = DealCampaign::query()
                ->with(['products.product'])
                ->find($this->inspectingCampaignId)
                ?->products ?? collect();
        }

        $selectedIds = collect($this->selectedProducts)->pluck('product_id')->all();
        $productResults = $this->productSearchResults($selectedIds);

        return view('livewire.admin.deals.index', [
            'campaigns' => $campaigns,
            'productResults' => $productResults,
            'inspectedProducts' => $inspectedProducts,
            'now' => now(),
        ])->layout('layouts.admin', [
            'title' => 'Deal of the Day',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Deal of the Day'],
            ],
        ]);
    }

    /**
     * @param  list<int>  $excludeIds
     * @return Collection<int, Product>
     */
    private function productSearchResults(array $excludeIds): Collection
    {
        $term = trim($this->productSearch);
        if ($term === '') {
            return collect();
        }

        return Product::query()
            ->where('is_active', true)
            ->where(function ($q) use ($term): void {
                $q->where('name', 'like', '%'.$term.'%')
                    ->orWhere('sku', 'like', '%'.$term.'%');
            })
            ->when($excludeIds !== [], fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->orderBy('name')
            ->limit(12)
            ->get();
    }

    private function hydrateSelectedProductsFromLegacy(): void
    {
        if ($this->selectedProducts !== []) {
            if (
                count($this->selectedProducts) === 1
                && $this->productId !== ''
                && (string) $this->selectedProducts[0]['product_id'] === (string) $this->productId
                && $this->dealPriceRupees !== ''
            ) {
                $this->selectedProducts[0]['deal_price_rupees'] = $this->dealPriceRupees;
            }

            return;
        }

        if ($this->productId === '') {
            return;
        }

        $product = Product::query()->whereKey((int) $this->productId)->first();
        if ($product === null) {
            return;
        }

        $this->selectedProducts = [
            $this->selectedProductRow($product, $this->dealPriceRupees),
        ];
    }

    private function syncLegacyFieldsFromSelection(): void
    {
        $first = $this->selectedProducts[0] ?? null;
        $this->productId = $first !== null ? (string) $first['product_id'] : '';
        $this->dealPriceRupees = $first['deal_price_rupees'] ?? '';
    }

    /**
     * @return array{
     *     product_id: int,
     *     name: string,
     *     sku: string,
     *     unit_label: string,
     *     catalogue_paise: int,
     *     deal_price_rupees: string
     * }
     */
    private function selectedProductRow(Product $product, string $dealPriceRupees): array
    {
        $unitQty = rtrim(rtrim(number_format((float) $product->unit_quantity, 3, '.', ''), '0'), '.');
        $unit = $product->unit_of_measure?->shortLabel() ?? '';

        return [
            'product_id' => (int) $product->id,
            'name' => (string) $product->name,
            'sku' => (string) $product->sku,
            'unit_label' => trim($unitQty.' '.$unit),
            'catalogue_paise' => (int) $product->selling_price_paise,
            'deal_price_rupees' => $dealPriceRupees,
        ];
    }

    private function mapServiceErrorField(string $field): string
    {
        if (preg_match('/^products\.(\d+)\.deal_price_paise$/', $field, $matches) === 1) {
            return 'selectedProducts.'.$matches[1].'.deal_price_rupees';
        }

        if (preg_match('/^products\.(\d+)\.product_id$/', $field, $matches) === 1) {
            return 'selectedProducts.'.$matches[1].'.product_id';
        }

        return match ($field) {
            'products' => 'dealPriceRupees',
            'ends_at' => 'endsAt',
            'starts_at' => 'startsAt',
            default => $field,
        };
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingCampaignId',
            'title',
            'productId',
            'dealPriceRupees',
            'selectedProducts',
            'productSearch',
            'bulkPercentOff',
        ]);
        $this->isActive = true;
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDay()->format('Y-m-d\TH:i');
    }
}
