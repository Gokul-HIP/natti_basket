<?php

namespace App\Livewire\Admin\FreeGifts;

use App\Models\CartGiftRule;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Services\CartGiftService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public ?int $editingRuleId = null;

    public string $name = '';

    public string $displayName = '';

    public string $thresholdRupees = '';

    public string $productId = '';

    public string $packageId = '';

    public bool $isActive = true;

    public string $displayOrder = '0';

    public function mount(): void
    {
        Gate::authorize('free-gifts.manage');
    }

    public function startCreate(): void
    {
        Gate::authorize('free-gifts.manage');
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'free-gift-form-modal');
    }

    public function startEdit(int $ruleId): void
    {
        Gate::authorize('free-gifts.manage');
        $rule = CartGiftRule::query()->findOrFail($ruleId);
        $this->resetValidation();
        $this->editingRuleId = $rule->id;
        $this->name = (string) $rule->name;
        $this->displayName = (string) ($rule->display_name ?? '');
        $this->thresholdRupees = number_format(((int) $rule->threshold_paise) / 100, 2, '.', '');
        $this->productId = (string) $rule->product_id;
        $this->packageId = (string) $rule->product_package_id;
        $this->isActive = (bool) $rule->is_active;
        $this->displayOrder = (string) $rule->display_order;
        $this->dispatch('open-modal', name: 'free-gift-form-modal');
    }

    public function updatedProductId(): void
    {
        $this->packageId = '';
        $default = ProductPackage::query()
            ->where('product_id', (int) $this->productId)
            ->where('is_default', true)
            ->first()
            ?? ProductPackage::query()->where('product_id', (int) $this->productId)->orderBy('display_order')->first();
        if ($default !== null) {
            $this->packageId = (string) $default->id;
        }
    }

    public function saveRule(CartGiftService $gifts): void
    {
        Gate::authorize('free-gifts.manage');

        $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'displayName' => ['nullable', 'string', 'max:180'],
            'thresholdRupees' => ['required', 'numeric', 'gt:0'],
            'productId' => ['required', 'integer'],
            'packageId' => ['required', 'integer'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
        ]);

        $payload = [
            'name' => $this->name,
            'display_name' => $this->displayName !== '' ? $this->displayName : null,
            'threshold_paise' => (int) round(((float) $this->thresholdRupees) * 100),
            'product_id' => (int) $this->productId,
            'product_package_id' => (int) $this->packageId,
            'is_active' => $this->isActive,
            'display_order' => (int) $this->displayOrder,
        ];

        try {
            if ($this->editingRuleId !== null) {
                $rule = CartGiftRule::query()->findOrFail($this->editingRuleId);
                $gifts->updateRule(auth()->user(), $rule, $payload);
                $toast = 'Free gift updated';
            } else {
                $gifts->createRule(auth()->user(), $payload);
                $toast = 'Free gift created';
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
        $this->dispatch('close-modal', name: 'free-gift-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: $toast, message: 'Gift milestone saved.');
    }

    public function toggleActive(int $ruleId, CartGiftService $gifts): void
    {
        Gate::authorize('free-gifts.manage');
        $rule = CartGiftRule::query()->findOrFail($ruleId);
        $gifts->updateRule(auth()->user(), $rule, ['is_active' => ! $rule->is_active]);
        $this->dispatch('naati-toast', type: 'success', title: 'Status updated', message: 'Gift rule active flag changed.');
    }

    public function deleteRule(int $ruleId, CartGiftService $gifts): void
    {
        Gate::authorize('free-gifts.manage');
        $rule = CartGiftRule::query()->findOrFail($ruleId);

        try {
            $gifts->deleteRule(auth()->user(), $rule);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to delete gift rule.';
            $this->dispatch('naati-toast', type: 'error', title: 'Delete blocked', message: (string) $message);

            return;
        }

        $this->dispatch('naati-toast', type: 'info', title: 'Gift rule deleted', message: 'Milestone removed.');
    }

    public function render(): View
    {
        $rules = CartGiftRule::query()
            ->with(['product', 'package'])
            ->withCount('claims')
            ->orderBy('threshold_paise')
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate(15);

        $products = Product::query()
            ->publishable()
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name']);

        $packages = $this->productId !== ''
            ? ProductPackage::query()
                ->where('product_id', (int) $this->productId)
                ->orderBy('display_order')
                ->orderBy('id')
                ->get()
            : collect();

        return view('livewire.admin.free-gifts.index', [
            'rules' => $rules,
            'products' => $products,
            'packages' => $packages,
        ])->layout('layouts.admin', [
            'title' => 'Free Gifts',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Free Gifts'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(['editingRuleId', 'name', 'displayName', 'thresholdRupees', 'productId', 'packageId']);
        $this->isActive = true;
        $this->displayOrder = '0';
    }
}
