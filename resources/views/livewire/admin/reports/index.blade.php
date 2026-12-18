<div class="space-y-6">
    <x-admin.page-header
        title="Reports & Analytics"
        subtitle="Audit-safe financial collections, refund summaries, and immutable order-line product performance in Asia/Kolkata."
    >
        <x-slot:actions>
            @if (auth()->user()?->can('dashboard.view'))
                <x-admin.button :href="route('admin.dashboard')" variant="secondary" icon="arrow_back" wire:navigate>
                    Back to Dashboard
                </x-admin.button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    @include('livewire.admin.reports.partials.period-filter', ['period' => $period, 'preset' => $preset, 'periodError' => $periodError])

    @if ($canViewFinancial && $financialSummary !== null)
        <section class="space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="font-headline-md text-primary font-bold">Financial Reports</h2>
                    <p class="font-body-sm text-outline">Non-sandbox captured payments and processed order refunds by event timestamp.</p>
                </div>
                <x-admin.badge variant="info">Financial Access Authorized</x-admin.badge>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <a href="{{ route('admin.reports.revenue', $queryParams) }}" wire:navigate class="group block bg-card rounded-card border border-card-border p-5 shadow-card hover:shadow-card-hover transition-all">
                    <div class="flex items-center justify-between">
                        <span class="font-label-sm uppercase text-outline tracking-wider">Revenue Summary</span>
                        <span class="material-symbols-outlined text-secondary text-[22px] group-hover:translate-x-0.5 transition-transform">trending_up</span>
                    </div>
                    <div class="mt-3 font-display-lg text-primary font-data-mono">{{ $money->formatPaise($financialSummary['net_revenue_paise']) }}</div>
                    <p class="font-body-sm text-on-surface-variant mt-1">Net revenue (captured payments minus processed order refunds).</p>
                    <div class="mt-4 pt-3 border-t border-card-border/70 flex items-center justify-between text-body-sm font-semibold text-secondary">
                        <span>Open Revenue Summary</span>
                        <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                    </div>
                </a>

                <a href="{{ route('admin.reports.collections', $queryParams) }}" wire:navigate class="group block bg-card rounded-card border border-card-border p-5 shadow-card hover:shadow-card-hover transition-all">
                    <div class="flex items-center justify-between">
                        <span class="font-label-sm uppercase text-outline tracking-wider">Payment Collections</span>
                        <span class="material-symbols-outlined text-secondary text-[22px] group-hover:translate-x-0.5 transition-transform">payments</span>
                    </div>
                    <div class="mt-3 font-display-lg text-primary font-data-mono">{{ $money->formatPaise($financialSummary['captured_paise']) }}</div>
                    <p class="font-body-sm text-on-surface-variant mt-1">{{ number_format($financialSummary['captured_count']) }} captured payments across {{ number_format($financialSummary['distinct_paid_orders_count']) }} paid orders.</p>
                    <div class="mt-4 pt-3 border-t border-card-border/70 flex items-center justify-between text-body-sm font-semibold text-secondary">
                        <span>Open Payment Collections</span>
                        <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                    </div>
                </a>

                <a href="{{ route('admin.reports.refunds', $queryParams) }}" wire:navigate class="group block bg-card rounded-card border border-card-border p-5 shadow-card hover:shadow-card-hover transition-all">
                    <div class="flex items-center justify-between">
                        <span class="font-label-sm uppercase text-outline tracking-wider">Refund Summary</span>
                        <span class="material-symbols-outlined text-secondary text-[22px] group-hover:translate-x-0.5 transition-transform">currency_exchange</span>
                    </div>
                    <div class="mt-3 font-display-lg text-primary font-data-mono">{{ $money->formatPaise($financialSummary['processed_refunds_paise']) }}</div>
                    <p class="font-body-sm text-on-surface-variant mt-1">
                        {{ number_format($financialSummary['processed_refunds_count']) }} processed order refunds.
                        @if ($financialSummary['has_orphan_gateway_refunds'])
                            Orphan gateway refunds: {{ $money->formatPaise($financialSummary['orphan_gateway_refunds_paise']) }}.
                        @endif
                    </p>
                    <div class="mt-4 pt-3 border-t border-card-border/70 flex items-center justify-between text-body-sm font-semibold text-secondary">
                        <span>Open Refund Summary</span>
                        <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                    </div>
                </a>
            </div>
        </section>
    @endif

    <section class="space-y-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Product &amp; Package Sales Reports</h2>
                <p class="font-body-sm text-outline">Immutable order-item snapshots on paid non-sandbox orders. Incompatible package units are never combined.</p>
            </div>
            <x-admin.badge variant="neutral">Operational Catalogue</x-admin.badge>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <a href="{{ route('admin.reports.products', $queryParams) }}" wire:navigate class="group block bg-card rounded-card border border-card-border p-5 shadow-card hover:shadow-card-hover transition-all">
                <div class="flex items-center justify-between">
                    <span class="font-label-sm uppercase text-outline tracking-wider">Product Sales</span>
                    <span class="material-symbols-outlined text-secondary text-[22px] group-hover:translate-x-0.5 transition-transform">eco</span>
                </div>
                <div class="mt-3 font-display-lg text-primary font-data-mono">{{ number_format($productLinesCount) }}</div>
                <p class="font-body-sm text-on-surface-variant mt-1">Distinct product/package/basket lines sold in the selected period (free gifts &amp; cancelled orders excluded).</p>
                <div class="mt-4 pt-3 border-t border-card-border/70 flex items-center justify-between text-body-sm font-semibold text-secondary">
                    <span>Open Product Sales</span>
                    <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </div>
            </a>

            <a href="{{ route('admin.reports.packages', $queryParams) }}" wire:navigate class="group block bg-card rounded-card border border-card-border p-5 shadow-card hover:shadow-card-hover transition-all">
                <div class="flex items-center justify-between">
                    <span class="font-label-sm uppercase text-outline tracking-wider">Package Sales</span>
                    <span class="material-symbols-outlined text-secondary text-[22px] group-hover:translate-x-0.5 transition-transform">inventory_2</span>
                </div>
                <div class="mt-3 font-display-lg text-primary font-data-mono">{{ number_format($packageLinesCount) }}</div>
                <p class="font-body-sm text-on-surface-variant mt-1">Storefront package variants kept distinct by package label and unit of measure.</p>
                <div class="mt-4 pt-3 border-t border-card-border/70 flex items-center justify-between text-body-sm font-semibold text-secondary">
                    <span>Open Package Sales</span>
                    <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </div>
            </a>

            <a href="{{ route('admin.reports.weekly-baskets', $queryParams) }}" wire:navigate class="group block bg-card rounded-card border border-card-border p-5 shadow-card hover:shadow-card-hover transition-all">
                <div class="flex items-center justify-between">
                    <span class="font-label-sm uppercase text-outline tracking-wider">Weekly Vegetable Basket Sales</span>
                    <span class="material-symbols-outlined text-secondary text-[22px] group-hover:translate-x-0.5 transition-transform">shopping_basket</span>
                </div>
                <div class="mt-3 font-display-lg text-primary font-data-mono">{{ number_format($basketLinesCount) }}</div>
                <p class="font-body-sm text-on-surface-variant mt-1">Weekly baskets counted once per basket line without expanding component snapshots.</p>
                <div class="mt-4 pt-3 border-t border-card-border/70 flex items-center justify-between text-body-sm font-semibold text-secondary">
                    <span>Open Weekly Basket Sales</span>
                    <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </div>
            </a>
        </div>
    </section>
</div>
