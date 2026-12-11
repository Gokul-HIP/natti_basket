<?php

namespace App\Livewire\Admin\Deals;

use App\Models\DealCampaign;
use App\Models\Product;
use App\Services\DealCampaignService;
use Illuminate\Contracts\View\View;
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

    public string $productId = '';

    public string $dealPriceRupees = '';

    public bool $isActive = true;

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
    }

    public function startEdit(int $campaignId): void
    {
        Gate::authorize('deals.manage');

        $campaign = DealCampaign::query()->with('products')->findOrFail($campaignId);
        $firstProduct = $campaign->products->first();

        $this->resetValidation();
        $this->editingCampaignId = $campaign->id;
        $this->inspectingCampaignId = null;
        $this->title = $campaign->title;
        $this->startsAt = $campaign->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i');
        $this->endsAt = $campaign->ends_at?->format('Y-m-d\TH:i') ?? now()->addDay()->format('Y-m-d\TH:i');
        $this->productId = $firstProduct !== null ? (string) $firstProduct->product_id : '';
        $this->dealPriceRupees = $firstProduct !== null
            ? number_format($firstProduct->deal_price_paise / 100, 2, '.', '')
            : '';
        $this->isActive = (bool) $campaign->is_active;
    }

    public function inspectProducts(int $campaignId): void
    {
        Gate::authorize('deals.view');
        DealCampaign::query()->findOrFail($campaignId);
        $this->inspectingCampaignId = $campaignId;
    }

    public function clearInspect(): void
    {
        $this->inspectingCampaignId = null;
    }

    public function saveCampaign(DealCampaignService $service): void
    {
        Gate::authorize('deals.manage');

        $this->validate([
            'title' => ['required', 'string', 'max:180'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
            'productId' => ['required', 'integer', 'exists:products,id'],
            'dealPriceRupees' => ['required', 'numeric', 'min:0.01'],
        ]);

        $payload = [
            'title' => $this->title,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'is_active' => $this->isActive,
            'products' => [
                [
                    'product_id' => (int) $this->productId,
                    'deal_price_paise' => (int) round(((float) $this->dealPriceRupees) * 100),
                ],
            ],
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
                $livewireField = match ($field) {
                    'products' => 'dealPriceRupees',
                    'ends_at' => 'endsAt',
                    'starts_at' => 'startsAt',
                    default => $field,
                };

                foreach ($messages as $message) {
                    $this->addError($livewireField, $message);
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
            ->withCount('products')
            ->orderByDesc('id')
            ->paginate(15);

        $inspectedProducts = collect();
        if ($this->inspectingCampaignId !== null) {
            $inspectedProducts = DealCampaign::query()
                ->with(['products.product'])
                ->find($this->inspectingCampaignId)
                ?->products ?? collect();
        }

        $products = Product::query()->where('is_active', true)->orderBy('name')->limit(200)->get();

        return view('livewire.admin.deals.index', [
            'campaigns' => $campaigns,
            'products' => $products,
            'inspectedProducts' => $inspectedProducts,
        ])->layout('layouts.admin', [
            'title' => 'Deal of the Day',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Deal of the Day'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(['editingCampaignId', 'title', 'productId', 'dealPriceRupees']);
        $this->isActive = true;
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDay()->format('Y-m-d\TH:i');
    }
}
