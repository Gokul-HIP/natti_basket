<div class="space-y-6">
    <!-- Top Action Bar & Greeter -->
    <x-admin.page-header
        :title="$greeting"
        subtitle="{{ brand()->name() }} daily operations shell across regional fulfillment hubs, order dispatch, and stock telemetry."
    >
        <x-slot:eyebrow>
            <x-admin.badge variant="new" :dot="true">
                Phase 1 Operations Foundation
            </x-admin.badge>
            <span class="font-data-mono text-body-sm text-on-surface-variant inline-flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[16px] text-outline">calendar_today</span>
                {{ $todayFormatted }}
            </span>
            <span class="font-data-mono text-body-sm text-outline">
                Synced {{ $lastRefreshedAt }}
            </span>
        </x-slot:eyebrow>

        <!-- Controls & Quick Filters -->
        <div class="flex flex-wrap items-center gap-2 bg-surface-container-lowest border border-border-subtle p-1.5 rounded-xl shadow-card">
            <div class="w-44">
                <x-admin.select
                    wire:model.live="dateRange"
                    :options="$dateRangeOptions"
                    icon="event_note"
                    aria-label="Date range filter"
                />
            </div>

            <div class="w-36">
                <x-admin.select
                    wire:model.live="financialYear"
                    :options="$financialYearOptions"
                    icon="account_balance"
                    aria-label="Financial year filter"
                />
            </div>

            <x-admin.button
                variant="{{ $showDemoPreview ? 'accent' : 'outline' }}"
                size="sm"
                icon="{{ $showDemoPreview ? 'visibility_off' : 'preview' }}"
                wire:click="toggleDemoPreview"
            >
                {{ $showDemoPreview ? 'Exit Demo Preview' : 'Demo Layout Preview' }}
            </x-admin.button>

            <x-admin.button
                variant="primary"
                size="sm"
                icon="refresh"
                wire:click="refreshSnapshot"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove wire:target="refreshSnapshot">Refresh Data</span>
                <span wire:loading wire:target="refreshSnapshot">Refreshing...</span>
            </x-admin.button>
        </div>
    </x-admin.page-header>

    <!-- Livewire Loading Indicator -->
    <div wire:loading.flex wire:target="refreshSnapshot,dateRange,financialYear,toggleDemoPreview" class="items-center">
        <x-admin.loading-state label="Updating operations view..." />
    </div>

    <!-- Explicit Status Notice -->
    @if ($showDemoPreview)
        <x-admin.alert type="warning" title="Demonstration Preview Mode Active (Sample UI Data Only)">
            The figures and rows below are illustrative layout samples matching the {{ brand()->name() }} UI specification—they are <strong>not</strong> live production metrics. Turn off Demo Layout Preview to return to Phase 1 empty states.
        </x-admin.alert>
    @else
        <x-admin.alert type="info" title="Phase 1 Foundation Active — No Fabricated Metrics">
            Database tables for Orders, Customers, Inventory, and Deliveries will be introduced in subsequent phases. Use <strong>Demo Layout Preview</strong> above anytime to inspect the full populated layout.
        </x-admin.alert>
    @endif

    <!-- 8-Metric Executive KPI Grid (4 Primary Cards + 4 Operational Cards) -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 lg:gap-5">
        <!-- 1. Today's Revenue -->
        <x-admin.stat-card
            label="Today's Revenue"
            :value="$showDemoPreview ? '₹1,48,650' : '—'"
            :caption="$showDemoPreview ? 'Sample comparison vs yesterday' : 'Awaiting Orders & Payments module'"
            :badge="$showDemoPreview ? 'Demo Sample' : 'No Data Yet'"
            :badge-variant="$showDemoPreview ? 'warning' : 'neutral'"
        >
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Monthly Revenue</span>
                <span class="font-data-mono font-semibold text-primary">
                    {{ $showDemoPreview ? '₹38,42,800' : '—' }}
                </span>
            </div>
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Filter Scope</span>
                <span class="font-data-mono text-secondary font-semibold">{{ $financialYear }}</span>
            </div>
        </x-admin.stat-card>

        <!-- 2. Today's Orders & Pending Orders -->
        <x-admin.stat-card
            label="Today's Orders"
            :value="$showDemoPreview ? '104' : '0'"
            :unit="$showDemoPreview ? 'Orders' : 'Recorded'"
            :caption="$showDemoPreview ? 'Sample daily order velocity' : 'Orders table not created yet'"
            :badge="$showDemoPreview ? '18 Pending (Demo)' : 'Awaiting Phase 2'"
            :badge-variant="$showDemoPreview ? 'preparing' : 'neutral'"
        >
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Pending Orders</span>
                <x-admin.badge :variant="$showDemoPreview ? 'preparing' : 'neutral'">
                    {{ $showDemoPreview ? '18 In Queue' : '0' }}
                </x-admin.badge>
            </div>
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Ready for Dispatch</span>
                <span class="font-data-mono font-semibold text-secondary">
                    {{ $showDemoPreview ? '12 Batches' : '0' }}
                </span>
            </div>
        </x-admin.stat-card>

        <!-- 3. Ready for Dispatch & Delivered Orders -->
        <x-admin.stat-card
            label="Delivered Orders"
            :value="$showDemoPreview ? '59' : '0'"
            :unit="$showDemoPreview ? 'Delivered' : 'Completed'"
            :caption="$showDemoPreview ? 'Sample regional dispatch completions' : 'Delivery tracking connects in Phase 6'"
            :badge="$showDemoPreview ? 'Demo Sample' : 'No Data Yet'"
            :badge-variant="$showDemoPreview ? 'delivered' : 'neutral'"
        >
            <div class="grid grid-cols-2 gap-2 text-center">
                <div class="bg-surface-container-lowest border border-border-subtle p-2 rounded-lg">
                    <span class="block font-headline-md font-bold text-primary font-data-mono">
                        {{ $showDemoPreview ? '12' : '0' }}
                    </span>
                    <span class="text-[11px] text-outline uppercase font-semibold">Ready Dispatch</span>
                </div>
                <div class="bg-surface-container-lowest border border-border-subtle p-2 rounded-lg">
                    <span class="block font-headline-md font-bold text-primary font-data-mono">
                        {{ $showDemoPreview ? '26' : '0' }}
                    </span>
                    <span class="text-[11px] text-outline uppercase font-semibold">In Transit</span>
                </div>
            </div>
        </x-admin.stat-card>

        <!-- 4. Total Customers & Low Stock Products -->
        <x-admin.stat-card
            label="Total Customers"
            :value="$showDemoPreview ? '14,890' : '0'"
            :caption="$showDemoPreview ? 'Sample registered patron count' : 'Customers & Inventory modules pending'"
            :badge="$showDemoPreview ? 'Demo Sample' : 'No Data Yet'"
            :badge-variant="$showDemoPreview ? 'new' : 'neutral'"
        >
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Low Stock Products</span>
                <x-admin.badge :variant="$showDemoPreview ? 'danger' : 'neutral'">
                    {{ $showDemoPreview ? '4 Alerts (Demo)' : '0 Alerts' }}
                </x-admin.badge>
            </div>
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Monthly Revenue</span>
                <span class="font-data-mono font-semibold text-primary">
                    {{ $showDemoPreview ? '₹38.42 L' : '—' }}
                </span>
            </div>
        </x-admin.stat-card>
    </div>

    <!-- Analytics Placeholders Row 1: Revenue Overview + Sales Source -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Revenue Overview & Order Overview Chart Placeholder -->
        <div class="lg:col-span-8 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card flex flex-col justify-between space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[22px]">bar_chart</span>
                        <h2 class="font-headline-md text-primary font-bold">
                            Revenue &amp; Order Overview
                        </h2>
                    </div>
                    <p class="font-body-sm text-outline mt-0.5">
                        Hourly dispatch waves and revenue baseline placeholder ({{ $dateRangeOptions[$dateRange] ?? 'Today' }}).
                    </p>
                </div>

                <div class="inline-flex p-1 bg-surface-container-low rounded-lg border border-border-subtle text-body-sm">
                    @foreach (['hourly' => 'Hourly Waves', 'daily' => 'Daily Totals', 'weekly' => '7-Day Trend'] as $viewKey => $viewLabel)
                        <button
                            type="button"
                            wire:click="setChartView('{{ $viewKey }}')"
                            class="px-3 py-1 rounded-md transition-colors cursor-pointer {{ $chartView === $viewKey ? 'bg-surface-container-lowest text-primary font-semibold shadow-card' : 'text-outline hover:text-on-surface' }}"
                        >
                            {{ $viewLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($showDemoPreview)
                <div class="relative w-full h-64 pt-4">
                    <svg class="w-full h-full overflow-visible" preserveAspectRatio="none" viewBox="0 0 720 220" aria-label="Sample revenue and order overview visualization">
                        <defs>
                            <linearGradient id="naatiRevenueAreaGrad" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="var(--nb-brand-secondary)" stop-opacity="0.22"></stop>
                                <stop offset="100%" stop-color="var(--nb-brand-secondary)" stop-opacity="0.00"></stop>
                            </linearGradient>
                        </defs>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="20" y2="20"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="70" y2="70"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="120" y2="120"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="170" y2="170"></line>
                        <path d="M 30,150 C 90,140 150,110 210,120 C 270,130 330,80 390,95 C 450,110 510,60 570,75 C 630,90 690,110 710,105 L 710,190 L 30,190 Z" fill="url(#naatiRevenueAreaGrad)"></path>
                        <path d="M 30,150 C 90,140 150,110 210,120 C 270,130 330,80 390,95 C 450,110 510,60 570,75 C 630,90 690,110 710,105" fill="none" stroke="var(--nb-brand-on-primary-container)" stroke-dasharray="3,3" stroke-width="2"></path>
                        @foreach ([48 => [100, 90, 70, 30], 138 => [70, 120, 32, 38], 228 => [55, 135, 24, 31], 318 => [110, 80, 90, 20], 408 => [130, 60, 115, 15], 498 => [90, 100, 65, 25], 588 => [60, 130, 28, 32], 678 => [135, 55, 120, 15]] as $x => [$y1, $h1, $y2, $h2])
                            <rect class="fill-primary-container/20" height="{{ $h1 }}" rx="4" width="22" x="{{ $x }}" y="{{ $y1 }}"></rect>
                            <rect class="fill-secondary" height="{{ $h2 }}" rx="4" width="22" x="{{ $x }}" y="{{ $y2 }}"></rect>
                        @endforeach
                    </svg>
                    <div class="absolute top-2 left-6 sm:left-40 bg-primary text-on-primary px-2.5 py-1 rounded-md shadow-card text-label-sm font-data-mono flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-tertiary-fixed"></span>
                        Demo Preview ({{ ucfirst($chartView) }})
                    </div>
                </div>
            @else
                <div class="rounded-xl border border-dashed border-outline-variant bg-surface-container-low/40 py-6">
                    <x-admin.empty-state
                        icon="monitoring"
                        title="Revenue & Order Overview Chart Placeholder"
                        description="Time-series revenue and order volume telemetry for {{ strtoupper($chartView) }} view will render automatically once Orders and Payments tables are connected."
                    />
                </div>
            @endif

            <div class="pt-1 flex flex-col sm:flex-row sm:items-center justify-between text-body-sm text-outline gap-2 border-t border-border-subtle/60">
                <div class="flex items-center flex-wrap gap-4">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded bg-secondary"></span>
                        <span class="text-on-surface font-medium">Revenue Trend</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded bg-primary-container/20"></span>
                        <span class="text-on-surface font-medium">Order Volume</span>
                    </span>
                </div>
                <span class="font-data-mono text-label-sm text-secondary font-semibold">
                    Scope: {{ $financialYear }}
                </span>
            </div>
        </div>

        <!-- Sales Source Distribution Placeholder -->
        <div class="lg:col-span-4 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card flex flex-col justify-between space-y-4">
            <div>
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[22px]">pie_chart</span>
                        <h2 class="font-headline-md text-primary font-bold">Sales Sources</h2>
                    </div>
                    <x-admin.badge :variant="$showDemoPreview ? 'new' : 'neutral'">
                        {{ $showDemoPreview ? '104 DEMO' : '0 TOTAL' }}
                    </x-admin.badge>
                </div>
                <p class="font-body-sm text-outline mt-0.5">
                    Omni-channel split across retail &amp; assisted channels.
                </p>
            </div>

            @php
                $channels = $showDemoPreview
                    ? [
                        ['label' => 'Direct Web Portal', 'icon' => 'language', 'pct' => 52, 'amount' => '₹77,298', 'bar' => 'bg-secondary'],
                        ['label' => 'WhatsApp Direct Order', 'icon' => 'chat', 'pct' => 31, 'amount' => '₹46,081', 'bar' => 'bg-emerald-600'],
                        ['label' => 'Customer Phone Desk', 'icon' => 'call', 'pct' => 12, 'amount' => '₹17,838', 'bar' => 'bg-amber-600'],
                        ['label' => 'Admin Manual POS', 'icon' => 'edit_note', 'pct' => 5, 'amount' => '₹7,433', 'bar' => 'bg-outline'],
                    ]
                    : [
                        ['label' => 'Direct Web Portal', 'icon' => 'language', 'pct' => 0, 'amount' => '—', 'bar' => 'bg-secondary'],
                        ['label' => 'WhatsApp Direct Order', 'icon' => 'chat', 'pct' => 0, 'amount' => '—', 'bar' => 'bg-emerald-600'],
                        ['label' => 'Customer Phone Desk', 'icon' => 'call', 'pct' => 0, 'amount' => '—', 'bar' => 'bg-amber-600'],
                        ['label' => 'Admin Manual POS', 'icon' => 'edit_note', 'pct' => 0, 'amount' => '—', 'bar' => 'bg-outline'],
                    ];
            @endphp

            <div class="space-y-3">
                @foreach ($channels as $channel)
                    <div class="space-y-1">
                        <div class="flex justify-between items-center text-body-sm">
                            <span class="flex items-center gap-1.5 text-on-surface font-semibold">
                                <span class="material-symbols-outlined text-[16px] text-secondary">{{ $channel['icon'] }}</span>
                                {{ $channel['label'] }}
                            </span>
                            <span class="font-data-mono text-primary font-bold">
                                {{ $channel['pct'] }}%
                                <span class="text-outline font-normal ml-1">({{ $channel['amount'] }})</span>
                            </span>
                        </div>
                        <div class="w-full bg-surface-container-low rounded-full h-2">
                            <div class="{{ $channel['bar'] }} h-2 rounded-full transition-all duration-300" style="width: {{ $channel['pct'] }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="p-3 bg-surface-container-low rounded-lg flex items-center justify-between text-body-sm">
                <span class="text-on-surface-variant">Channel Telemetry</span>
                <span class="font-data-mono font-semibold text-secondary">
                    {{ $showDemoPreview ? 'WhatsApp Lead (Demo)' : 'Awaiting Orders' }}
                </span>
            </div>
        </div>
    </div>

    <!-- Analytics Row 2: Top-Selling Products & Delivery Performance Placeholders -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Top-Selling Products Placeholder -->
        <div class="lg:col-span-8 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-secondary text-[22px]">eco</span>
                    <div>
                        <h2 class="font-headline-md text-primary font-bold">Top-Selling Farm Fresh Produce</h2>
                        <p class="font-body-sm text-outline">High-velocity SKU leaderboard placeholder across active hubs.</p>
                    </div>
                </div>
                <x-admin.badge variant="neutral">Catalogue Module Pending</x-admin.badge>
            </div>

            @if ($showDemoPreview)
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    @foreach ([
                        ['rank' => '#1', 'name' => 'Tomato (Hybrid)', 'origin' => 'Kolar Belt', 'vol' => '240 kg', 'val' => '₹9,600', 'pct' => 90, 'icon' => 'nutrition'],
                        ['rank' => '#2', 'name' => 'Onion (Nashik)', 'origin' => 'Cured Bulbs', 'vol' => '310 kg', 'val' => '₹12,400', 'pct' => 96, 'icon' => 'grocery'],
                        ['rank' => '#3', 'name' => 'Coriander Greens', 'origin' => 'Hydroponic Lot', 'vol' => '180 bunches', 'val' => '₹3,600', 'pct' => 78, 'icon' => 'grass'],
                        ['rank' => '#4', 'name' => 'Toor Dal (Desi)', 'origin' => 'Unpolished Seed', 'vol' => '95 kg', 'val' => '₹13,300', 'pct' => 65, 'icon' => 'grain'],
                        ['rank' => '#5', 'name' => 'Drumstick', 'origin' => 'Morning Cut', 'vol' => '75 kg', 'val' => '₹4,500', 'pct' => 58, 'icon' => 'spa'],
                    ] as $product)
                        <div class="p-3.5 rounded-xl bg-surface-container-low border border-border-subtle/70 flex flex-col justify-between gap-3">
                            <div class="space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-secondary/15 text-secondary uppercase font-data-mono">Rank {{ $product['rank'] }}</span>
                                    <span class="material-symbols-outlined text-secondary text-[18px]">{{ $product['icon'] }}</span>
                                </div>
                                <h3 class="font-title-sm text-body-md text-primary font-bold">{{ $product['name'] }}</h3>
                                <p class="text-body-sm text-outline">{{ $product['origin'] }}</p>
                            </div>
                            <div class="space-y-1">
                                <div class="flex items-baseline justify-between font-data-mono text-body-sm">
                                    <span class="text-on-surface-variant">{{ $product['vol'] }}</span>
                                    <span class="font-bold text-primary">{{ $product['val'] }}</span>
                                </div>
                                <div class="w-full bg-surface-container-highest rounded-full h-1.5">
                                    <div class="bg-secondary h-1.5 rounded-full" style="width: {{ $product['pct'] }}%"></div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-outline-variant bg-surface-container-low/40 py-4">
                    <x-admin.empty-state
                        icon="spa"
                        title="No Product Velocity Data Yet"
                        description="Once Products, Categories, and Order Items are implemented, top-selling fresh produce rankings will appear here."
                    />
                </div>
            @endif
        </div>

        <!-- Delivery Performance Placeholder -->
        <div class="lg:col-span-4 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-secondary text-[22px]">local_shipping</span>
                    <h2 class="font-headline-md text-primary font-bold">Delivery Performance</h2>
                </div>
                <x-admin.badge :variant="$showDemoPreview ? 'ready' : 'neutral'">
                    {{ $showDemoPreview ? '98.4% SLA (Demo)' : 'Placeholder' }}
                </x-admin.badge>
            </div>

            <div class="space-y-3">
                <div class="p-3 rounded-xl bg-surface-container-low flex items-center justify-between">
                    <span class="font-body-sm text-on-surface-variant">On-Time Wave Completion</span>
                    <span class="font-data-mono font-bold text-primary">{{ $showDemoPreview ? '98.4%' : '—' }}</span>
                </div>
                <div class="p-3 rounded-xl bg-surface-container-low flex items-center justify-between">
                    <span class="font-body-sm text-on-surface-variant">Active Delivery Partners</span>
                    <span class="font-data-mono font-bold text-primary">{{ $showDemoPreview ? '14 Riders' : '0' }}</span>
                </div>
                <div class="p-3 rounded-xl bg-surface-container-low flex items-center justify-between">
                    <span class="font-body-sm text-on-surface-variant">Failed / Returned Runs</span>
                    <span class="font-data-mono font-bold text-secondary">{{ $showDemoPreview ? '0' : '—' }}</span>
                </div>
            </div>

            <p class="font-body-sm text-outline">
                Connects with Delivery Management, Local Stores, and Service Areas in the Delivery Operations phase.
            </p>
        </div>
    </div>

    <!-- Operational Action Center: Recent Orders + Alerts & Upcoming Deliveries -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        <!-- Recent Orders Table -->
        <div class="xl:col-span-8 bg-card rounded-card border border-card-border shadow-card overflow-hidden">
            <div class="p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-border-subtle">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[22px]">receipt_long</span>
                        <h2 class="font-headline-md text-primary font-bold">Recent Orders</h2>
                    </div>
                    <p class="font-body-sm text-outline mt-0.5">
                        Real-time checkout stream awaiting hub packing &amp; dispatch verification.
                    </p>
                </div>

                <div class="w-full sm:w-56">
                    <x-admin.input
                        wire:model.live.debounce.400ms="orderSearch"
                        icon="filter_list"
                        placeholder="Filter order # or customer..."
                        aria-label="Filter recent orders"
                    />
                </div>
            </div>

            @if ($showDemoPreview && count($demoOrders) > 0)
                <x-admin.table :headers="[
                    'Order ID',
                    'Customer',
                    'Source',
                    ['label' => 'Amount', 'class' => 'text-right'],
                    'Payment',
                    'Fulfillment',
                    ['label' => 'Action', 'class' => 'text-center'],
                ]">
                    @foreach ($demoOrders as $order)
                        <tr wire:key="demo-order-{{ $order['id'] }}" class="hover:bg-surface transition-colors h-11">
                            <td class="py-2.5 px-3 font-data-mono font-bold text-primary whitespace-nowrap">
                                {{ $order['id'] }}
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="font-semibold text-primary">{{ $order['customer'] }}</div>
                                <div class="text-outline text-label-sm font-data-mono">{{ $order['phone'] }}</div>
                            </td>
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-surface-container-low text-secondary text-label-sm font-semibold">
                                    <span class="material-symbols-outlined text-[12px]">{{ $order['source_icon'] }}</span>
                                    {{ $order['source'] }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-data-mono font-bold text-primary whitespace-nowrap">
                                {{ $order['amount'] }}
                            </td>
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1 font-semibold font-label-sm {{ $order['payment_ok'] === '1' ? 'text-secondary' : 'text-warning-text' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $order['payment_ok'] === '1' ? 'bg-secondary' : 'bg-brand-accent' }}"></span>
                                    {{ $order['payment'] }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <x-admin.badge :variant="$order['status_variant']">
                                    {{ $order['status'] }}
                                </x-admin.badge>
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <x-admin.button
                                    variant="secondary"
                                    size="xs"
                                    @click="$dispatch('naati-toast', { type: 'info', title: 'Demo Action', message: 'Order dispatch workflow connects in the Orders module.' })"
                                >
                                    {{ $order['action'] }}
                                </x-admin.button>
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                <x-admin.pagination :summary="'Showing '.count($demoOrders).' demonstration rows (sample preview)'">
                    <x-admin.badge variant="warning">Demo Only</x-admin.badge>
                </x-admin.pagination>
            @else
                <div class="py-6">
                    <x-admin.empty-state
                        icon="receipt_long"
                        title="No Orders in Phase 1"
                        description="Live customer orders from Web Store, WhatsApp, Phone Desk, and Manual Entry will stream here once the Orders module is built."
                    >
                        <x-admin.button variant="outline" size="sm" icon="preview" wire:click="toggleDemoPreview">
                            Preview Table Layout
                        </x-admin.button>
                    </x-admin.empty-state>
                </div>
                <x-admin.pagination summary="Showing 0 of 0 orders" />
            @endif
        </div>

        <!-- Right Column: Important Alerts & Upcoming Deliveries -->
        <div class="xl:col-span-4 space-y-5">
            <!-- Important Alerts -->
            <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-warning-text text-[22px]">notification_important</span>
                        <h2 class="font-headline-md text-primary font-bold">Important Alerts</h2>
                    </div>
                    <x-admin.badge :variant="$showDemoPreview ? 'warning' : 'neutral'">
                        {{ $showDemoPreview ? '2 Sample Alerts' : '0 Active' }}
                    </x-admin.badge>
                </div>

                @if ($showDemoPreview)
                    <div class="space-y-3">
                        <x-admin.alert type="warning" title="Demo: Orders Awaiting Partner Assignment">
                            <p>Sample morning delivery window alert for regional fleet routing.</p>
                            <div class="mt-2">
                                <button
                                    type="button"
                                    @click="$dispatch('open-modal', 'confirm-demo-dispatch')"
                                    class="text-label-sm font-semibold underline uppercase tracking-wider cursor-pointer"
                                >
                                    Preview Confirm Dialog →
                                </button>
                            </div>
                        </x-admin.alert>

                        <x-admin.alert type="error" title="Demo: Low Stock Threshold Alert">
                            Sample perishable inventory alert triggered when stock falls below cool-room threshold.
                        </x-admin.alert>
                    </div>
                @else
                    <x-admin.empty-state
                        icon="verified"
                        title="No Active Operational Alerts"
                        description="Dispatch delays, unassigned runs, and low-stock threshold warnings will surface here."
                    />
                @endif
            </div>

            <!-- Upcoming Deliveries -->
            <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-headline-md text-primary font-bold flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[20px]">schedule</span>
                        Upcoming Deliveries
                    </h3>
                    <span class="font-label-sm text-secondary font-semibold">Dispatch Waves</span>
                </div>

                @if ($showDemoPreview)
                    <div class="relative pl-6 space-y-4 before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-surface-container-highest">
                        <div class="relative space-y-1">
                            <span class="absolute -left-[22px] top-1.5 w-3 h-3 rounded-full bg-secondary ring-4 ring-surface-container-low"></span>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-title-sm text-body-md font-bold text-primary">11:00 AM – 01:00 PM</span>
                                <x-admin.badge variant="ready">32 Demo</x-admin.badge>
                            </div>
                            <p class="font-body-sm text-outline">Morning fulfillment route wave placeholder.</p>
                        </div>

                        <div class="relative space-y-1">
                            <span class="absolute -left-[22px] top-1.5 w-3 h-3 rounded-full bg-outline ring-4 ring-surface-container-low"></span>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-title-sm text-body-md font-bold text-on-surface-variant">04:00 PM – 07:00 PM</span>
                                <x-admin.badge variant="neutral">48 Demo</x-admin.badge>
                            </div>
                            <p class="font-body-sm text-outline">Evening route pre-sorting queue placeholder.</p>
                        </div>
                    </div>
                @else
                    <x-admin.empty-state
                        icon="local_shipping"
                        title="No Scheduled Waves Yet"
                        description="Delivery slots and fleet waves will appear once Delivery Management is connected."
                    />
                @endif
            </div>
        </div>
    </div>

    <!-- Reusable Confirmation Dialog (Demonstrates confirm-dialog component) -->
    <x-admin.confirm-dialog
        name="confirm-demo-dispatch"
        title="Fleet Assignment Preview"
        message="This confirmation dialog demonstrates reusable destructive/operational confirmation flows for Phase 2+ dispatch actions."
        confirm-label="Acknowledge"
        variant="primary"
    />
</div>
