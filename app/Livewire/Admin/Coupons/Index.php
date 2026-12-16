<?php

namespace App\Livewire\Admin\Coupons;

use App\Enums\CouponApplicationMode;
use App\Enums\CouponCooldownUnit;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Product;
use App\Services\CouponAdminService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public ?int $editingCouponId = null;

    public ?int $historyCouponId = null;

    public string $title = '';

    public string $code = '';

    public string $applicationMode = 'manual';

    public string $discountType = 'fixed';

    public string $discountValueRupees = '';

    public string $discountRatePercent = '';

    public string $maxDiscountRupees = '';

    public string $alternativeDiscountPercent = '';

    public string $minimumOrderValueRupees = '';

    public string $eligibilityScope = 'all_products';

    /** @var list<int> */
    public array $selectedProductIds = [];

    /** @var list<int> */
    public array $selectedCategoryIds = [];

    public string $productSearch = '';

    public string $categorySearch = '';

    public string $globalRedemptionLimit = '';

    public string $perCustomerLimit = '';

    public string $dailyPerCustomerLimit = '';

    public bool $cooldownEnabled = false;

    public string $cooldownValue = '';

    public string $cooldownUnit = 'hours';

    public string $startsAt = '';

    public string $endsAt = '';

    public string $priority = '100';

    public bool $isActive = true;

    public string $automaticCouponPrefix = '';

    public bool $storefrontCouponsEnabled = true;

    public function mount(CouponAdminService $service): void
    {
        Gate::authorize('coupons.view');
        $this->automaticCouponPrefix = $service->automaticCodePrefix();
        $this->storefrontCouponsEnabled = $service->storefrontCouponsEnabled();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }

    public function updatedEligibilityScope(string $value): void
    {
        if ($value === CouponEligibilityScope::AllProducts->value) {
            $this->selectedProductIds = [];
            $this->selectedCategoryIds = [];
        } elseif ($value === CouponEligibilityScope::SelectedProducts->value) {
            $this->selectedCategoryIds = [];
        } elseif ($value === CouponEligibilityScope::SelectedCategories->value) {
            $this->selectedProductIds = [];
        }

        $this->productSearch = '';
        $this->categorySearch = '';
    }

    public function updatedApplicationMode(string $value): void
    {
        // Manual → Automatic: clear any typed manual code.
        // Automatic → Manual: clear so the admin must enter a fresh manual code.
        $this->code = '';
        $this->resetValidation('code');
    }

    public function openCouponSettings(CouponAdminService $service): void
    {
        Gate::authorize('coupons.manage');
        $this->automaticCouponPrefix = $service->automaticCodePrefix();
        $this->storefrontCouponsEnabled = $service->storefrontCouponsEnabled();
        $this->resetValidation(['automaticCouponPrefix', 'storefrontCouponsEnabled']);
        $this->dispatch('open-modal', name: 'coupon-settings-modal');
    }

    public function saveCouponSettings(CouponAdminService $service): void
    {
        Gate::authorize('coupons.manage');

        $this->validate([
            'automaticCouponPrefix' => ['required', 'string', 'max:12'],
            'storefrontCouponsEnabled' => ['boolean'],
        ]);

        try {
            $this->automaticCouponPrefix = $service->updateAutomaticCodePrefix(
                auth()->user(),
                $this->automaticCouponPrefix,
            );
            $this->storefrontCouponsEnabled = $service->updateStorefrontCouponsEnabled(
                auth()->user(),
                $this->storefrontCouponsEnabled,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $livewireField = match ($field) {
                    'automatic_coupon_prefix' => 'automaticCouponPrefix',
                    'allow_manual_entry', 'storefront_coupons_enabled' => 'storefrontCouponsEnabled',
                    default => $field,
                };
                foreach ($messages as $message) {
                    $this->addError($livewireField, $message);
                }
            }

            return;
        }

        $this->dispatch('close-modal', name: 'coupon-settings-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Coupon settings saved', message: 'Coupon settings updated.');
    }

    public function startCreate(): void
    {
        Gate::authorize('coupons.manage');
        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'coupon-form-modal');
    }

    public function startEdit(int $couponId): void
    {
        Gate::authorize('coupons.manage');

        $coupon = Coupon::query()->with(['products:id,name', 'categories:id,name'])->findOrFail($couponId);

        $this->resetValidation();
        $this->editingCouponId = $coupon->id;
        $this->historyCouponId = null;
        $this->title = $coupon->title;
        $this->code = (string) ($coupon->code ?? '');
        $this->applicationMode = $coupon->application_mode?->value ?? CouponApplicationMode::Manual->value;
        $this->discountType = $coupon->discount_type?->value ?? CouponDiscountType::Fixed->value;
        $this->discountValueRupees = $coupon->discount_value_paise !== null
            ? number_format($coupon->discount_value_paise / 100, 2, '.', '')
            : '';
        $this->discountRatePercent = $coupon->discount_rate_bps !== null
            ? number_format($coupon->discount_rate_bps / 100, 2, '.', '')
            : '';
        $this->maxDiscountRupees = $coupon->max_discount_paise !== null
            ? number_format($coupon->max_discount_paise / 100, 2, '.', '')
            : '';
        $this->alternativeDiscountPercent = $coupon->alternative_discount_bps !== null
            ? number_format($coupon->alternative_discount_bps / 100, 2, '.', '')
            : '';
        $this->minimumOrderValueRupees = $coupon->minimum_order_value_paise !== null
            ? number_format($coupon->minimum_order_value_paise / 100, 2, '.', '')
            : '';
        $this->eligibilityScope = $coupon->eligibility_scope?->value ?? CouponEligibilityScope::AllProducts->value;
        $this->selectedProductIds = $coupon->products->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $this->selectedCategoryIds = $coupon->categories->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $this->productSearch = '';
        $this->categorySearch = '';
        $this->globalRedemptionLimit = $coupon->global_redemption_limit !== null ? (string) $coupon->global_redemption_limit : '';
        $this->perCustomerLimit = $coupon->per_customer_limit !== null ? (string) $coupon->per_customer_limit : '';
        $this->dailyPerCustomerLimit = $coupon->daily_per_customer_limit !== null ? (string) $coupon->daily_per_customer_limit : '';
        $this->cooldownEnabled = (bool) $coupon->cooldown_enabled;
        $this->cooldownValue = $coupon->cooldown_value !== null ? (string) $coupon->cooldown_value : '';
        $this->cooldownUnit = $coupon->cooldown_unit?->value ?? CouponCooldownUnit::Hours->value;
        $this->startsAt = $coupon->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $coupon->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->priority = (string) $coupon->priority;
        $this->isActive = (bool) $coupon->is_active;
        $this->dispatch('open-modal', name: 'coupon-form-modal');
    }

    public function addProduct(int $productId): void
    {
        Gate::authorize('coupons.manage');

        if (! Product::query()->whereKey($productId)->where('is_active', true)->exists()) {
            return;
        }

        if (! in_array($productId, $this->selectedProductIds, true)) {
            $this->selectedProductIds[] = $productId;
        }

        $this->productSearch = '';
    }

    public function removeProduct(int $productId): void
    {
        Gate::authorize('coupons.manage');
        $this->selectedProductIds = array_values(array_filter(
            $this->selectedProductIds,
            static fn (int $id): bool => $id !== $productId,
        ));
    }

    public function addCategory(int $categoryId): void
    {
        Gate::authorize('coupons.manage');

        if (! Category::query()->whereKey($categoryId)->where('is_active', true)->exists()) {
            return;
        }

        if (! in_array($categoryId, $this->selectedCategoryIds, true)) {
            $this->selectedCategoryIds[] = $categoryId;
        }

        $this->categorySearch = '';
    }

    public function removeCategory(int $categoryId): void
    {
        Gate::authorize('coupons.manage');
        $this->selectedCategoryIds = array_values(array_filter(
            $this->selectedCategoryIds,
            static fn (int $id): bool => $id !== $categoryId,
        ));
    }

    public function viewHistory(int $couponId): void
    {
        Gate::authorize('coupons.view');
        Coupon::query()->findOrFail($couponId);
        $this->historyCouponId = $couponId;
        $this->dispatch('open-modal', name: 'coupon-history-modal');
    }

    public function clearHistory(): void
    {
        $this->historyCouponId = null;
        $this->dispatch('close-modal', name: 'coupon-history-modal');
    }

    public function saveCoupon(CouponAdminService $service): void
    {
        Gate::authorize('coupons.manage');

        $codeRules = $this->applicationMode === CouponApplicationMode::Manual->value
            ? ['required', 'string', 'max:40']
            : ['nullable', 'string', 'max:40'];

        $this->validate([
            'title' => ['required', 'string', 'max:180'],
            'applicationMode' => ['required', 'in:manual,automatic'],
            'discountType' => ['required', 'in:fixed,percentage'],
            'code' => $codeRules,
            'eligibilityScope' => ['required', 'in:all_products,selected_products,selected_categories,combined'],
            'priority' => ['required', 'integer', 'min:0'],
            'selectedProductIds' => ['array'],
            'selectedProductIds.*' => ['integer'],
            'selectedCategoryIds' => ['array'],
            'selectedCategoryIds.*' => ['integer'],
        ]);

        try {
            $payload = $this->formPayload();

            if ($this->editingCouponId !== null) {
                $coupon = Coupon::query()->findOrFail($this->editingCouponId);
                $service->update(auth()->user(), $coupon, $payload);
                $toast = 'Coupon updated';
            } else {
                $service->create(auth()->user(), $payload);
                $toast = 'Coupon created';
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
        $this->dispatch('close-modal', name: 'coupon-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: $toast, message: 'Coupon saved successfully.');
    }

    public function toggleActive(int $couponId, CouponAdminService $service): void
    {
        Gate::authorize('coupons.manage');

        $coupon = Coupon::query()->findOrFail($couponId);

        try {
            $service->update(auth()->user(), $coupon, [
                'is_active' => ! $coupon->is_active,
            ]);
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Update failed', message: collect($e->errors())->flatten()->first() ?? 'Unable to update coupon.');

            return;
        }

        $this->dispatch('naati-toast', type: 'success', title: 'Coupon status updated', message: 'Active flag changed.');
    }

    public function render(): View
    {
        $now = now();

        $coupons = Coupon::query()
            ->when($this->search !== '', function ($q): void {
                $term = '%'.$this->search.'%';
                $q->where(function ($inner) use ($term): void {
                    $inner->where('title', 'like', $term)->orWhere('code', 'like', $term);
                });
            })
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($this->statusFilter === 'live', function ($q) use ($now): void {
                $q->where('is_active', true)
                    ->where(function ($inner) use ($now): void {
                        $inner->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                    })
                    ->where(function ($inner) use ($now): void {
                        $inner->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                    });
            })
            ->when($this->statusFilter === 'scheduled', function ($q) use ($now): void {
                $q->where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', $now);
            })
            ->when($this->statusFilter === 'ended', function ($q) use ($now): void {
                $q->whereNotNull('ends_at')->where('ends_at', '<=', $now);
            })
            ->orderByDesc('id')
            ->paginate(15);

        $redemptions = collect();
        if ($this->historyCouponId !== null) {
            $redemptions = CouponRedemption::query()
                ->with(['order:id,order_code', 'customerProfile.user:id,name'])
                ->where('coupon_id', $this->historyCouponId)
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        $selectedProducts = $this->resolveSelectedProducts();
        $selectedCategories = $this->resolveSelectedCategories();

        return view('livewire.admin.coupons.index', [
            'coupons' => $coupons,
            'redemptions' => $redemptions,
            'selectedProducts' => $selectedProducts,
            'selectedCategories' => $selectedCategories,
            'productSuggestions' => $this->productSuggestions(),
            'categorySuggestions' => $this->categorySuggestions(),
            'eligibilityOptions' => CouponEligibilityScope::options(),
            'cooldownUnitOptions' => CouponCooldownUnit::options(),
            'now' => $now,
            'showsProductSelector' => in_array($this->eligibilityScope, [
                CouponEligibilityScope::SelectedProducts->value,
                CouponEligibilityScope::Combined->value,
            ], true),
            'showsCategorySelector' => in_array($this->eligibilityScope, [
                CouponEligibilityScope::SelectedCategories->value,
                CouponEligibilityScope::Combined->value,
            ], true),
        ])->layout('layouts.admin', [
            'title' => 'Coupons',
            'breadcrumbs' => [
                ['label' => 'Promotions'],
                ['label' => 'Coupons'],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formPayload(): array
    {
        $includeProducts = in_array($this->eligibilityScope, [
            CouponEligibilityScope::SelectedProducts->value,
            CouponEligibilityScope::Combined->value,
        ], true);
        $includeCategories = in_array($this->eligibilityScope, [
            CouponEligibilityScope::SelectedCategories->value,
            CouponEligibilityScope::Combined->value,
        ], true);

        $payload = [
            'title' => $this->title,
            'code' => $this->applicationMode === CouponApplicationMode::Manual->value ? $this->code : null,
            'application_mode' => $this->applicationMode,
            'discount_type' => $this->discountType,
            'eligibility_scope' => $this->eligibilityScope,
            'product_ids' => $includeProducts ? array_values(array_unique(array_map('intval', $this->selectedProductIds))) : [],
            'category_ids' => $includeCategories ? array_values(array_unique(array_map('intval', $this->selectedCategoryIds))) : [],
            'is_active' => $this->isActive,
            'priority' => (int) $this->priority,
            'cooldown_enabled' => $this->cooldownEnabled,
            'starts_at' => $this->startsAt !== '' ? $this->startsAt : null,
            'ends_at' => $this->endsAt !== '' ? $this->endsAt : null,
            'global_redemption_limit' => $this->globalRedemptionLimit !== '' ? (int) $this->globalRedemptionLimit : null,
            'per_customer_limit' => $this->perCustomerLimit !== '' ? (int) $this->perCustomerLimit : null,
            'daily_per_customer_limit' => $this->dailyPerCustomerLimit !== '' ? (int) $this->dailyPerCustomerLimit : null,
            'max_discount_paise' => $this->maxDiscountRupees !== '' ? (int) round(((float) $this->maxDiscountRupees) * 100) : null,
            'minimum_order_value_paise' => $this->minimumOrderValueRupees !== '' ? (int) round(((float) $this->minimumOrderValueRupees) * 100) : null,
            'alternative_discount_bps' => $this->alternativeDiscountPercent !== '' ? (int) round(((float) $this->alternativeDiscountPercent) * 100) : null,
        ];

        if ($this->discountType === CouponDiscountType::Fixed->value) {
            $payload['discount_value_paise'] = (int) round(((float) $this->discountValueRupees) * 100);
        } else {
            $payload['discount_rate_bps'] = (int) round(((float) $this->discountRatePercent) * 100);
        }

        if ($this->cooldownEnabled) {
            $payload['cooldown_value'] = (int) $this->cooldownValue;
            $payload['cooldown_unit'] = $this->cooldownUnit;
        }

        return $payload;
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingCouponId',
            'title',
            'code',
            'discountValueRupees',
            'discountRatePercent',
            'maxDiscountRupees',
            'alternativeDiscountPercent',
            'minimumOrderValueRupees',
            'selectedProductIds',
            'selectedCategoryIds',
            'productSearch',
            'categorySearch',
            'globalRedemptionLimit',
            'perCustomerLimit',
            'dailyPerCustomerLimit',
            'cooldownValue',
            'startsAt',
            'endsAt',
        ]);
        $this->applicationMode = CouponApplicationMode::Manual->value;
        $this->discountType = CouponDiscountType::Fixed->value;
        $this->eligibilityScope = CouponEligibilityScope::AllProducts->value;
        $this->cooldownEnabled = false;
        $this->cooldownUnit = CouponCooldownUnit::Hours->value;
        $this->priority = '100';
        $this->isActive = true;
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function resolveSelectedProducts(): array
    {
        if ($this->selectedProductIds === []) {
            return [];
        }

        $names = Product::query()
            ->whereIn('id', $this->selectedProductIds)
            ->pluck('name', 'id');

        return collect($this->selectedProductIds)
            ->map(static fn (int $id): array => [
                'id' => $id,
                'label' => (string) ($names[$id] ?? ('#'.$id)),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function resolveSelectedCategories(): array
    {
        if ($this->selectedCategoryIds === []) {
            return [];
        }

        $names = Category::query()
            ->whereIn('id', $this->selectedCategoryIds)
            ->pluck('name', 'id');

        return collect($this->selectedCategoryIds)
            ->map(static fn (int $id): array => [
                'id' => $id,
                'label' => (string) ($names[$id] ?? ('#'.$id)),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    private function productSuggestions(): Collection
    {
        $term = trim($this->productSearch);

        return Product::query()
            ->where('is_active', true)
            ->when($term !== '', function ($q) use ($term): void {
                $like = '%'.$term.'%';
                $q->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)->orWhere('sku', 'like', $like);
                });
            })
            ->whereNotIn('id', $this->selectedProductIds === [] ? [0] : $this->selectedProductIds)
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'sku'])
            ->map(static fn (Product $product): array => [
                'id' => $product->id,
                'label' => $product->name.($product->sku ? ' ('.$product->sku.')' : ''),
            ]);
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    private function categorySuggestions(): Collection
    {
        $term = trim($this->categorySearch);

        return Category::query()
            ->where('is_active', true)
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
            ->whereNotIn('id', $this->selectedCategoryIds === [] ? [0] : $this->selectedCategoryIds)
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name'])
            ->map(static fn (Category $category): array => [
                'id' => $category->id,
                'label' => $category->name,
            ]);
    }
}
