<?php

namespace App\Livewire\Admin\LastMinuteAdditions;

use App\Models\LastMinuteAddition;
use App\Models\Product;
use App\Services\CartService;
use App\Services\LastMinuteAdditionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public ?int $editingAdditionId = null;

    public string $productId = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public bool $isActive = true;

    public function mount(): void
    {
        Gate::authorize('last-minute-additions.manage');
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDay()->format('Y-m-d\TH:i');
    }

    public function startCreate(): void
    {
        Gate::authorize('last-minute-additions.manage');
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'lma-form-modal');
    }

    public function startEdit(int $additionId): void
    {
        Gate::authorize('last-minute-additions.manage');

        $addition = LastMinuteAddition::query()->findOrFail($additionId);

        $this->resetValidation();
        $this->editingAdditionId = $addition->id;
        $this->productId = (string) $addition->product_id;
        $this->startsAt = $addition->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i');
        $this->endsAt = $addition->ends_at?->format('Y-m-d\TH:i') ?? now()->addDay()->format('Y-m-d\TH:i');
        $this->isActive = (bool) $addition->is_active;
        $this->dispatch('open-modal', name: 'lma-form-modal');
    }

    public function saveAddition(LastMinuteAdditionService $service): void
    {
        Gate::authorize('last-minute-additions.manage');

        $this->validate([
            'productId' => ['required', 'integer'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
        ]);

        try {
            if ($this->editingAdditionId !== null) {
                $addition = LastMinuteAddition::query()->findOrFail($this->editingAdditionId);
                $service->update(auth()->user(), $addition, [
                    'starts_at' => $this->startsAt,
                    'ends_at' => $this->endsAt,
                    'is_active' => $this->isActive,
                ]);
                $toast = 'LMA updated';
            } else {
                $service->create(auth()->user(), [
                    'product_id' => (int) $this->productId,
                    'starts_at' => $this->startsAt,
                    'ends_at' => $this->endsAt,
                    'is_active' => $this->isActive,
                ]);
                $toast = 'LMA saved';
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'lma-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: $toast, message: 'Last-Minute Addition configured.');
    }

    public function toggleActive(int $additionId, LastMinuteAdditionService $service): void
    {
        Gate::authorize('last-minute-additions.manage');

        $addition = LastMinuteAddition::query()->findOrFail($additionId);
        $service->update(auth()->user(), $addition, [
            'is_active' => ! $addition->is_active,
        ]);

        $this->dispatch('naati-toast', type: 'success', title: 'LMA status updated', message: 'Active flag changed.');
    }

    public function moveOrder(int $additionId, string $direction, LastMinuteAdditionService $service): void
    {
        Gate::authorize('last-minute-additions.manage');
        $service->moveOrder(auth()->user(), $additionId, $direction);
        $this->dispatch('naati-toast', type: 'success', title: 'Order updated', message: 'Display sequence changed.');
    }

    public function render(): View
    {
        $additions = LastMinuteAddition::query()
            ->with('product')
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->paginate(15);

        $products = Product::query()->where('is_active', true)->orderBy('name')->limit(200)->get();

        // Live offers that the storefront still hides (out of stock, inactive category, ...).
        $service = app(LastMinuteAdditionService::class);
        $carts = app(CartService::class);
        $storefrontBlocks = [];
        foreach ($additions as $addition) {
            if ($addition->is_active && $addition->isWindowOpen(now())) {
                $reason = $service->evaluateStorefrontEligibility($addition, $carts)['reason'];
                if ($reason !== null) {
                    $storefrontBlocks[$addition->id] = $reason;
                }
            }
        }

        return view('livewire.admin.last-minute-additions.index', [
            'additions' => $additions,
            'products' => $products,
            'storefrontBlocks' => $storefrontBlocks,
        ])->layout('layouts.admin', [
            'title' => 'Last-Minute Additions',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Last-Minute Additions'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(['editingAdditionId', 'productId']);
        $this->isActive = true;
        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt = now()->addDay()->format('Y-m-d\TH:i');
    }
}
