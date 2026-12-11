<div class="space-y-6">
    <x-admin.page-header title="Coupons" subtitle="Manual and automatic coupon offers with limits and cooldown." />

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-admin.card :title="$editingCouponId ? 'Edit coupon #'.$editingCouponId : 'Create coupon'" class="xl:col-span-1">
            @can('coupons.manage')
                <form wire:submit="saveCoupon" class="space-y-3">
                    <x-admin.input label="Title" wire:model="title" />
                    <x-admin.select label="Mode" wire:model.live="applicationMode" :options="['manual' => 'Manual', 'automatic' => 'Automatic']" />
                    @if ($applicationMode === 'manual')
                        <x-admin.input label="Code" wire:model="code" />
                    @elseif ($editingCouponId && filled($code))
                        <x-admin.input
                            label="Code"
                            wire:model="code"
                            readonly
                            hint="System-generated code. Customers do not need to enter this code."
                        />
                    @else
                        <p class="text-body-sm text-outline">An automatic coupon code will be generated when you save.</p>
                    @endif
                    <x-admin.select label="Discount type" wire:model.live="discountType" :options="['fixed' => 'Fixed', 'percentage' => 'Percentage']" />
                    @if ($discountType === 'fixed')
                        <x-admin.input label="Amount (₹)" type="number" step="0.01" wire:model="discountValueRupees" />
                    @else
                        <x-admin.input label="Rate (%)" type="number" step="0.01" wire:model="discountRatePercent" />
                        <x-admin.input label="Max discount (₹)" type="number" step="0.01" wire:model="maxDiscountRupees" />
                    @endif
                    <x-admin.input label="Alternative discount (%)" type="number" step="0.01" wire:model="alternativeDiscountPercent" />
                    <x-admin.input label="Minimum order (₹)" type="number" step="0.01" wire:model="minimumOrderValueRupees" />
                    <x-admin.select label="Eligibility" wire:model.live="eligibilityScope" :options="$eligibilityOptions" />
                    @if ($showsProductSelector)
                        <x-admin.searchable-multi-select
                            label="Products"
                            search-model="productSearch"
                            :selected-items="$selectedProducts"
                            :suggestions="$productSuggestions"
                            add-method="addProduct"
                            remove-method="removeProduct"
                            search-placeholder="Search products by name or SKU"
                            empty-selected="No products selected."
                            empty-suggestions="No active products match."
                            :error="$errors->first('product_ids') ?: $errors->first('selectedProductIds')"
                        />
                    @endif
                    @if ($showsCategorySelector)
                        <x-admin.searchable-multi-select
                            label="Categories"
                            search-model="categorySearch"
                            :selected-items="$selectedCategories"
                            :suggestions="$categorySuggestions"
                            add-method="addCategory"
                            remove-method="removeCategory"
                            search-placeholder="Search categories by name"
                            empty-selected="No categories selected."
                            empty-suggestions="No active categories match."
                            :error="$errors->first('category_ids') ?: $errors->first('selectedCategoryIds')"
                        />
                    @endif
                    <x-admin.input label="Global limit" type="number" wire:model="globalRedemptionLimit" />
                    <x-admin.input label="Per-customer limit" type="number" wire:model="perCustomerLimit" />
                    <x-admin.input label="Daily per-customer limit" type="number" wire:model="dailyPerCustomerLimit" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="cooldownEnabled" /> Cooldown enabled</label>
                    @if ($cooldownEnabled)
                        <x-admin.input label="Cooldown value" type="number" wire:model="cooldownValue" />
                        <x-admin.select label="Cooldown unit" wire:model="cooldownUnit" :options="$cooldownUnitOptions" />
                    @endif
                    <x-admin.input label="Starts at" type="datetime-local" wire:model="startsAt" />
                    <x-admin.input label="Ends at" type="datetime-local" wire:model="endsAt" />
                    <x-admin.input label="Priority" type="number" wire:model="priority" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive" /> Active</label>
                    <div class="flex flex-wrap gap-2">
                        <x-admin.button type="submit" variant="primary" size="sm">{{ $editingCouponId ? 'Update coupon' : 'Save coupon' }}</x-admin.button>
                        @if ($editingCouponId)
                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startCreate">Cancel edit</x-admin.button>
                        @endif
                    </div>
                </form>
            @else
                <p class="text-sm text-[var(--nb-text-secondary)]">You can view coupons but cannot manage them.</p>
            @endcan
        </x-admin.card>

        <x-admin.card title="All coupons" class="xl:col-span-2">
            <div class="mb-3">
                <x-admin.input placeholder="Search title or code" wire:model.live.debounce.300ms="search" />
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="py-2 pr-3">Title</th>
                            <th class="py-2 pr-3">Code</th>
                            <th class="py-2 pr-3">Mode</th>
                            <th class="py-2 pr-3">Discount</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($coupons as $coupon)
                            <tr class="border-t border-[var(--nb-border)]" wire:key="coupon-{{ $coupon->id }}">
                                <td class="py-2 pr-3">{{ $coupon->title }}</td>
                                <td class="py-2 pr-3">{{ $coupon->code ?? '—' }}</td>
                                <td class="py-2 pr-3">{{ $coupon->application_mode?->label() }}</td>
                                <td class="py-2 pr-3">
                                    @if ($coupon->discount_type?->value === 'fixed')
                                        ₹{{ number_format($coupon->discount_value_paise / 100, 2) }}
                                    @else
                                        {{ number_format(($coupon->discount_rate_bps ?? 0) / 100, 2) }}%
                                    @endif
                                </td>
                                <td class="py-2 pr-3">
                                    <x-admin.badge :variant="$coupon->is_active ? 'success' : 'neutral'">
                                        {{ $coupon->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                                <td class="py-2">
                                    <div class="flex flex-wrap gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="viewHistory({{ $coupon->id }})">History</x-admin.button>
                                        @can('coupons.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $coupon->id }})">Edit</x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $coupon->id }})">
                                                {{ $coupon->is_active ? 'Deactivate' : 'Activate' }}
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-[var(--nb-text-secondary)]">No coupons yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $coupons->links() }}</div>
        </x-admin.card>
    </div>

    @if ($historyCouponId)
        <x-admin.card title="Redemption history" subtitle="Latest 50 claims for coupon #{{ $historyCouponId }}">
            <div class="mb-3">
                <x-admin.button type="button" variant="secondary" size="sm" wire:click="clearHistory">Close</x-admin.button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="py-2 pr-3">ID</th>
                            <th class="py-2 pr-3">Order</th>
                            <th class="py-2 pr-3">Customer</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2 pr-3">Amount</th>
                            <th class="py-2">Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($redemptions as $redemption)
                            <tr class="border-t border-[var(--nb-border)]">
                                <td class="py-2 pr-3">{{ $redemption->id }}</td>
                                <td class="py-2 pr-3">{{ $redemption->order?->order_code ?? '—' }}</td>
                                <td class="py-2 pr-3">{{ $redemption->customerProfile?->user?->name ?? ('#'.$redemption->customer_profile_id) }}</td>
                                <td class="py-2 pr-3">{{ $redemption->status?->value ?? $redemption->status }}</td>
                                <td class="py-2 pr-3">₹{{ number_format(($redemption->total_discount_paise ?? 0) / 100, 2) }}</td>
                                <td class="py-2">{{ $redemption->updated_at }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-[var(--nb-text-secondary)]">No redemptions yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>
    @endif
</div>
