<div class="space-y-6">
    <x-admin.page-header
        title="Coupons"
        subtitle="Manual and automatic coupon offers with limits and cooldown."
    >
        <x-slot:actions>
            @can('coupons.manage')
                <x-admin.button type="button" variant="secondary" icon="settings" wire:click="openCouponSettings">
                    Coupon settings
                </x-admin.button>
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New coupon
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card>
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="w-full lg:max-w-sm">
                <x-admin.input
                    placeholder="Search title or code"
                    icon="search"
                    wire:model.live.debounce.300ms="search"
                />
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ([
                    'all' => 'All',
                    'live' => 'Live',
                    'scheduled' => 'Scheduled',
                    'ended' => 'Ended',
                    'active' => 'Active',
                    'inactive' => 'Inactive',
                ] as $value => $label)
                    <button
                        type="button"
                        wire:click="setStatusFilter('{{ $value }}')"
                        class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $statusFilter === $value ? 'border-[var(--nb-brand-secondary)] bg-[var(--nb-brand-secondary)]/10 text-[var(--nb-brand-secondary)]' : 'border-[var(--nb-border)] text-[var(--nb-text-secondary)] hover:bg-[var(--nb-surface-muted)]' }}"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($coupons->isEmpty())
            <x-admin.empty-state
                icon="sell"
                title="No coupons found"
                description="Create a coupon or adjust search and status filters."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Title</th>
                            <th class="px-4 py-3 font-medium">Code</th>
                            <th class="px-4 py-3 font-medium">Mode</th>
                            <th class="px-4 py-3 font-medium">Discount</th>
                            <th class="px-4 py-3 font-medium">Window</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($coupons as $coupon)
                            @php
                                $starts = $coupon->starts_at;
                                $ends = $coupon->ends_at;
                                $isEnded = $ends !== null && $ends <= $now;
                                $isScheduled = $coupon->is_active && $starts !== null && $starts > $now;
                                $isLive = $coupon->is_active
                                    && ! $isEnded
                                    && ($starts === null || $starts <= $now);

                                if (! $coupon->is_active) {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                } elseif ($isLive) {
                                    $statusLabel = 'Live';
                                    $statusVariant = 'success';
                                } elseif ($isScheduled) {
                                    $statusLabel = 'Scheduled';
                                    $statusVariant = 'new';
                                } elseif ($isEnded) {
                                    $statusLabel = 'Ended';
                                    $statusVariant = 'neutral';
                                } else {
                                    $statusLabel = 'Active';
                                    $statusVariant = 'success';
                                }

                                $windowLabel = 'Open';
                                if ($starts || $ends) {
                                    $from = $starts?->timezone(config('app.timezone'))->format('j M, g:i A') ?? '—';
                                    $to = $ends?->timezone(config('app.timezone'))->format('j M, g:i A') ?? '—';
                                    $windowLabel = $from.' → '.$to;
                                }
                            @endphp
                            <tr wire:key="coupon-{{ $coupon->id }}">
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $coupon->title }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-[var(--nb-text-secondary)]">{{ $coupon->code ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$coupon->application_mode?->value === 'automatic' ? 'new' : 'neutral'">
                                        {{ $coupon->application_mode?->label() ?? '—' }}
                                    </x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-primary)]">
                                    @if ($coupon->discount_type?->value === 'fixed')
                                        ₹{{ rtrim(rtrim(number_format(($coupon->discount_value_paise ?? 0) / 100, 2, '.', ''), '0'), '.') }}
                                    @else
                                        {{ rtrim(rtrim(number_format(($coupon->discount_rate_bps ?? 0) / 100, 2, '.', ''), '0'), '.') }}%
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-[var(--nb-text-secondary)]">{{ $windowLabel }}</td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$statusVariant" :dot="true">{{ $statusLabel }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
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
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $coupons->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal
        name="coupon-form-modal"
        :title="$editingCouponId ? 'Edit coupon' : 'New coupon'"
        size="5xl"
    >
        @can('coupons.manage')
            <form wire:submit="saveCoupon" class="space-y-5">
                <section class="space-y-3 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)]/40 p-4">
                    <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Basics</h3>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <x-admin.input label="Title" wire:model="title" />
                        </div>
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
                            <p class="self-end text-sm text-[var(--nb-text-secondary)]">An automatic coupon code will be generated when you save.</p>
                        @endif
                    </div>
                    <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                        <div>
                            <div class="text-sm font-medium text-[var(--nb-text-primary)]">Active</div>
                            <p class="text-xs text-[var(--nb-text-secondary)]">Inactive coupons are excluded from selection.</p>
                        </div>
                        <x-admin.toggle wire:model.live="isActive" />
                    </div>
                </section>

                <section class="space-y-3 rounded-xl border border-[var(--nb-border)] p-4">
                    <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Discount</h3>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <x-admin.select label="Discount type" wire:model.live="discountType" :options="['fixed' => 'Fixed', 'percentage' => 'Percentage']" />
                        @if ($discountType === 'fixed')
                            <x-admin.input label="Amount (₹)" type="number" step="0.01" wire:model="discountValueRupees" />
                        @else
                            <x-admin.input label="Rate (%)" type="number" step="0.01" wire:model="discountRatePercent" />
                            <x-admin.input label="Max discount (₹)" type="number" step="0.01" wire:model="maxDiscountRupees" />
                        @endif
                        <x-admin.input
                            label="Alternate discount (%)"
                            type="number"
                            step="0.01"
                            wire:model="alternativeDiscountPercent"
                            hint="Optional. Used when the cart mixes eligible and other products; applied to the merchandise subtotal (excluding baskets, gifts, and delivery). Leave blank to keep product-specific discounts only."
                        />
                    </div>
                </section>

                <section class="space-y-3 rounded-xl border border-[var(--nb-border)] p-4">
                    <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Eligibility & limits</h3>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <x-admin.select label="Eligibility" wire:model.live="eligibilityScope" :options="$eligibilityOptions" />
                        <x-admin.input label="Minimum order (₹)" type="number" step="0.01" wire:model="minimumOrderValueRupees" />
                        <x-admin.input label="Global limit" type="number" wire:model="globalRedemptionLimit" />
                        <x-admin.input label="Per-customer limit" type="number" wire:model="perCustomerLimit" />
                        <x-admin.input label="Daily per-customer limit" type="number" wire:model="dailyPerCustomerLimit" />
                    </div>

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

                    <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)]/50 p-3">
                        <div>
                            <div class="text-sm font-medium text-[var(--nb-text-primary)]">Cooldown</div>
                            <p class="text-xs text-[var(--nb-text-secondary)]">Require a wait after a redeemed claim.</p>
                        </div>
                        <x-admin.toggle wire:model.live="cooldownEnabled" />
                    </div>
                    @if ($cooldownEnabled)
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                            <x-admin.input label="Cooldown value" type="number" wire:model="cooldownValue" />
                            <x-admin.select label="Cooldown unit" wire:model="cooldownUnit" :options="$cooldownUnitOptions" />
                        </div>
                    @endif
                </section>

                <section class="space-y-3 rounded-xl border border-[var(--nb-border)] p-4">
                    <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Schedule</h3>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                        <x-admin.input label="Starts at" type="datetime-local" wire:model="startsAt" />
                        <x-admin.input label="Ends at" type="datetime-local" wire:model="endsAt" />
                        <x-admin.input label="Priority" type="number" wire:model="priority" />
                    </div>
                </section>

                <div class="flex flex-wrap justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" @click="$dispatch('close-modal', 'coupon-form-modal')">
                        Cancel
                    </x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">
                        {{ $editingCouponId ? 'Update coupon' : 'Save coupon' }}
                    </x-admin.button>
                </div>
            </form>
        @else
            <p class="text-sm text-[var(--nb-text-secondary)]">You can view coupons but cannot manage them.</p>
        @endcan
    </x-admin.modal>

    <x-admin.modal name="coupon-settings-modal" title="Coupon settings" maxWidth="md">
        @can('coupons.manage')
            <form wire:submit="saveCouponSettings" class="space-y-4">
                <x-admin.input
                    label="Automatic coupon prefix"
                    wire:model="automaticCouponPrefix"
                    hint="2–12 characters, A–Z / 0–9 / hyphen, must end with a hyphen. Applies only to newly generated automatic codes."
                />
                <label class="flex items-start gap-3 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 cursor-pointer">
                    <input
                        type="checkbox"
                        wire:model="storefrontCouponsEnabled"
                        class="mt-1 rounded border-[var(--nb-border)] text-[var(--nb-brand-secondary)] focus:ring-[var(--nb-brand-secondary)]"
                        data-testid="admin-storefront-coupons-enabled"
                    />
                    <span>
                        <span class="block text-sm font-semibold text-[var(--nb-text-primary)]">Enable coupons on storefront</span>
                        <span class="block text-xs text-[var(--nb-text-secondary)] mt-1">
                            When enabled, customers can apply eligible automatic offers or enter coupon codes during checkout.
                            When disabled, all storefront coupon functionality is hidden.
                        </span>
                    </span>
                </label>
                <div class="flex justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', 'coupon-settings-modal')">
                        Cancel
                    </x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">Save settings</x-admin.button>
                </div>
            </form>
        @endcan
    </x-admin.modal>

    <x-admin.modal name="coupon-history-modal" title="Redemption history" maxWidth="3xl">
        <div class="mb-3 flex items-center justify-between gap-3">
            <p class="text-sm text-[var(--nb-text-secondary)]">Latest 50 claims for coupon #{{ $historyCouponId }}</p>
            <x-admin.button type="button" variant="secondary" size="sm" wire:click="clearHistory">Close</x-admin.button>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                <thead class="bg-[var(--nb-surface-muted)]">
                    <tr class="text-left text-[var(--nb-text-secondary)]">
                        <th class="px-3 py-2 font-medium">ID</th>
                        <th class="px-3 py-2 font-medium">Order</th>
                        <th class="px-3 py-2 font-medium">Customer</th>
                        <th class="px-3 py-2 font-medium">Status</th>
                        <th class="px-3 py-2 font-medium">Amount</th>
                        <th class="px-3 py-2 font-medium">Updated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--nb-border)]">
                    @forelse ($redemptions as $redemption)
                        <tr>
                            <td class="px-3 py-2">{{ $redemption->id }}</td>
                            <td class="px-3 py-2">{{ $redemption->order?->order_code ?? '—' }}</td>
                            <td class="px-3 py-2">{{ $redemption->customerProfile?->user?->name ?? ('#'.$redemption->customer_profile_id) }}</td>
                            <td class="px-3 py-2">{{ $redemption->status?->value ?? $redemption->status }}</td>
                            <td class="px-3 py-2">₹{{ number_format(($redemption->total_discount_paise ?? 0) / 100, 2) }}</td>
                            <td class="px-3 py-2">{{ $redemption->updated_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-6 text-center text-[var(--nb-text-secondary)]">No redemptions yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin.modal>
</div>
