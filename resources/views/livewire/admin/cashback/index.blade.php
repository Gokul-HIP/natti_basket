<div class="space-y-6" data-testid="admin-cashback-page">
    @php
        $money = static fn (int $paise): string => '₹'.number_format($paise / 100, 2);
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">Cashback</h1>
            <p class="mt-0.5 font-body-md text-on-surface-variant">
                Product cashback is credited to the customer wallet after delivery and taken back in proportion when items are refunded.
            </p>
            <p class="mt-1 text-body-sm text-outline" data-testid="cashback-status-line">{{ $statusLine }}</p>
        </div>
        @if ($canManage)
            <x-admin.button variant="outline" size="sm" icon="settings" wire:click="openSettings" data-testid="cashback-settings-button">Settings</x-admin.button>
        @endif
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5" data-testid="cashback-totals">
        <x-admin.stat-card label="Total credited" :value="$money($totals['credited_paise'])" icon="redeem" data-testid="cashback-total-credited" />
        <x-admin.stat-card label="Total reversed" :value="$money($totals['reversed_paise'])" icon="undo" data-testid="cashback-total-reversed" />
        <x-admin.stat-card label="Net cashback" :value="$money($totals['net_paise'])" icon="savings" data-testid="cashback-total-net" />
        <x-admin.stat-card label="Pending" :value="$money($totals['pending_paise'])" caption="Earned on paid orders, not delivered yet" icon="hourglass_top" data-testid="cashback-total-pending" />
        <x-admin.stat-card label="Customer wallets" :value="$money($totals['wallet_balance_paise'])" caption="Total balance of all customers" icon="account_balance_wallet" data-testid="cashback-total-wallets" />
    </div>

    <!-- Settings popup -->
    @if ($canManage)
    <x-admin.modal name="cashback-settings-modal" title="Cashback Settings" maxWidth="lg" :confirm-close="true">
    <form wire:submit="saveSettings" id="cashback-settings-form" class="space-y-4" data-testid="cashback-settings-card">
        <p class="font-body-sm text-outline">Orders placed while cashback is on still earn it after they are delivered, even if you switch it off later.</p>

        <div class="flex items-center justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-3">
            <div>
                <div class="font-semibold text-primary">Cashback is {{ $cashbackEnabled ? 'on' : 'off' }}</div>
                <p class="text-body-sm text-outline">When off, new orders earn no cashback and customers see no cashback anywhere.</p>
            </div>
            @if ($canManage)
                <x-admin.toggle wire:model.live="cashbackEnabled" aria-label="Cashback enabled" data-testid="cashback-enabled-switch" />
            @else
                <x-admin.badge :variant="$cashbackEnabled ? 'ready' : 'neutral'" :dot="true">{{ $cashbackEnabled ? 'On' : 'Off' }}</x-admin.badge>
            @endif
        </div>

        <div class="space-y-1.5">
            <label for="cashback_min_order" class="block font-label-md text-on-surface font-semibold">Minimum order amount for cashback (₹)</label>
            <input
                id="cashback_min_order"
                type="number"
                min="0"
                step="0.01"
                wire:model="minimumOrderRupees"
                @disabled(! $canManage)
                data-testid="cashback-min-order"
                class="w-full max-w-xs rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
            />
            <p class="text-body-sm text-outline">Items total after discounts, without the delivery fee. Below this amount the order earns no cashback. 0 means no minimum.</p>
            @error('minimumOrderRupees')
                <p class="text-body-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <p class="text-body-sm text-on-surface-variant" data-testid="cashback-destination-note">Cashback is credited to the customer wallet.</p>

    </form>
        <x-slot:footer>
            <x-admin.button variant="outline" size="sm" @click="requestClose()" data-testid="cashback-settings-cancel">Cancel</x-admin.button>
            <x-admin.button type="submit" form="cashback-settings-form" variant="primary" size="sm" icon="save" wire:loading.attr="disabled" wire:target="saveSettings" data-testid="cashback-settings-save">Save Settings</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
    @endif

    <!-- Filters -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
        <div class="grid grid-cols-1 items-center gap-3 md:grid-cols-6 xl:grid-cols-12">
            <div class="md:col-span-3 xl:col-span-5">
                <x-admin.input wire:model.live.debounce.400ms="search" icon="search" placeholder="Search product name or SKU..." aria-label="Search products" />
            </div>
            <div class="md:col-span-3 xl:col-span-3">
                <x-admin.select wire:model.live="categoryFilter" :options="$categoryOptions" placeholder="All Categories" icon="category" aria-label="Filter by category" />
            </div>
            <div class="md:col-span-4 xl:col-span-3">
                <x-admin.select
                    wire:model.live="cashbackFilter"
                    :options="['all' => 'Cashback: All', 'set' => 'Cashback set', 'not_set' => 'Cashback not set']"
                    aria-label="Filter by cashback"
                />
            </div>
            <div class="flex justify-end md:col-span-2 xl:col-span-1">
                <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="resetFilters" title="Reset filters" aria-label="Reset filters" />
            </div>
        </div>
    </div>

    <!-- Product table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden" data-testid="cashback-products">
        @if ($products->count() > 0)
            <x-admin.table :headers="['Product', 'Category', 'Cashback', 'Status', 'Orders', 'Credited', 'Reversed', 'Actions']">
                @foreach ($products as $product)
                    @php
                        $thumbUrl = $product->primaryImage ? $media->urlFor($product->primaryImage->path) : null;
                        $isSet = $product->cashback_type !== \App\Enums\ProductCashbackType::None && (int) $product->cashback_value > 0;
                        $rule = match (true) {
                            ! $isSet => '—',
                            $product->cashback_type === \App\Enums\ProductCashbackType::Percent => rtrim(rtrim(number_format($product->cashback_value / 100, 2, '.', ''), '0'), '.').'%',
                            default => '₹'.rtrim(rtrim(number_format($product->cashback_value / 100, 2, '.', ''), '0'), '.').' / unit',
                        };
                    @endphp
                    <tr wire:key="cashback-product-{{ $product->id }}" class="hover:bg-surface-container-low/40 transition-colors" data-testid="cashback-product-row">
                        <td class="min-w-[220px] px-3 py-3.5">
                            <div class="flex items-center gap-3">
                                @if ($thumbUrl)
                                    <img src="{{ $thumbUrl }}" alt="{{ $product->name }}" class="h-11 w-11 shrink-0 rounded-lg border border-border-subtle object-cover" />
                                @else
                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-border-subtle bg-surface-subtle text-outline">
                                        <span class="material-symbols-outlined text-[20px]">spa</span>
                                    </div>
                                @endif
                                <span class="font-semibold text-primary">{{ $product->name }}</span>
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5 text-body-sm text-on-surface-variant">{{ $product->category?->name ?? 'Uncategorized' }}</td>
                        <td class="whitespace-nowrap px-3 py-3.5 font-data-mono font-bold text-primary" data-testid="cashback-product-rule">{{ $rule }}</td>
                        <td class="whitespace-nowrap px-3 py-3.5">
                            <x-admin.badge :variant="$isSet ? 'ready' : 'neutral'" :dot="true">{{ $isSet ? 'Active' : 'None' }}</x-admin.badge>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5 font-data-mono">{{ (int) $product->cashback_orders_count }}</td>
                        <td class="whitespace-nowrap px-3 py-3.5 font-data-mono">{{ $money((int) $product->cashback_credited_paise) }}</td>
                        <td class="whitespace-nowrap px-3 py-3.5 font-data-mono">{{ $money((int) $product->cashback_reversed_paise_total) }}</td>
                        <td class="whitespace-nowrap px-3 py-3.5">
                            @can('update', $product)
                                <a
                                    href="{{ route('admin.products.edit', $product) }}"
                                    class="inline-flex min-h-9 items-center gap-1 rounded-lg px-2.5 py-1.5 text-body-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-subtle hover:text-primary"
                                    title="Edit product"
                                >
                                    <span class="material-symbols-outlined text-[18px]">edit</span> Edit
                                </a>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($products->hasPages())
                <div class="px-4 py-3 border-t border-border-subtle">
                    {{ $products->links() }}
                </div>
            @endif
        @else
            <div class="p-8">
                <x-admin.empty-state icon="redeem" title="No products found" description="Try a different search or filter." />
            </div>
        @endif
    </div>
</div>
