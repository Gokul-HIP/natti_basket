<div class="space-y-6">
    <!-- Top Action Bar & Greeter -->
    <x-admin.page-header
        :title="$greeting"
        subtitle="{{ brand()->name() }} daily operations across regional fulfillment hubs, order dispatch, and stock telemetry."
    >
        <x-slot:eyebrow>
            <x-admin.badge variant="new" :dot="true">
                Live Operations Dashboard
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

            @if ($canViewFinancial)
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
            @endif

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
    <div wire:loading.flex wire:target="refreshSnapshot,dateRange,financialYear,chartView,toggleDemoPreview,orderSearch" class="items-center">
        <x-admin.loading-state label="Updating operations view..." />
    </div>

    <!-- Explicit Status Notice -->
    @if ($showDemoPreview)
        <x-admin.alert type="warning" title="Demonstration Preview Mode Active (Sample UI Data Only)">
            The figures and rows below are illustrative layout samples matching the {{ brand()->name() }} UI specification—they are <strong>not</strong> live production metrics. Turn off Demo Layout Preview to return to live database metrics.
        </x-admin.alert>
    @else
        <x-admin.alert type="info" title="Live Metrics — Asia/Kolkata Business Day">
            Period: <strong>{{ $metrics['period_label'] }}</strong>.
            @if ($canViewFinancial)
                Revenue is net of processed refunds from paid non-sandbox captures only.
                Sales sources attribute paid non-sandbox captures to <strong>storefront</strong> and <strong>admin</strong> channels.
            @else
                Showing operational metrics for your authorized role.
            @endif
        </x-admin.alert>
    @endif

    <!-- 8-Metric Executive KPI Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 {{ $canViewFinancial ? 'xl:grid-cols-4' : 'xl:grid-cols-3' }} gap-4 lg:gap-5">
        @if ($canViewFinancial)
        <!-- 1. Today's Revenue -->
        <x-admin.stat-card
            :label="$revenueCardLabel"
            :value="$showDemoPreview ? '₹1,48,650' : $money->formatPaise($metrics['revenue_paise'] ?? 0)"
            :caption="$showDemoPreview ? 'Sample comparison vs yesterday' : 'Net of paid captures after processed refunds'"
            :badge="$showDemoPreview ? 'Demo Sample' : $metrics['period_label']"
            :badge-variant="$showDemoPreview ? 'warning' : 'new'"
            class="min-h-[11.5rem]"
        >
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Monthly Revenue</span>
                <span class="font-data-mono font-semibold text-primary">
                    {{ $showDemoPreview ? '₹38,42,800' : $money->formatPaiseCompact($metrics['monthly_revenue_paise'] ?? 0) }}
                </span>
            </div>
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">{{ $metrics['fy_label'] }}</span>
                <span class="font-data-mono text-secondary font-semibold">
                    {{ $showDemoPreview ? '₹'.number_format(3842800) : $money->formatPaiseCompact($metrics['fy_revenue_paise'] ?? 0) }}
                </span>
            </div>
        </x-admin.stat-card>
        @endif

        <!-- 2. Today's Orders & Pending Orders -->
        <x-admin.stat-card
            :label="$ordersCardLabel"
            :value="$showDemoPreview ? '104' : (string) $metrics['orders_count']"
            :unit="$showDemoPreview ? 'Orders' : 'Placed'"
            :caption="$showDemoPreview ? 'Sample daily order velocity' : 'Orders placed in the selected period'"
            :badge="$showDemoPreview ? '18 Pending (Demo)' : $metrics['pending_count'].' Pending'"
            :badge-variant="$showDemoPreview ? 'preparing' : ($metrics['pending_count'] > 0 ? 'preparing' : 'neutral')"
            class="min-h-[11.5rem]"
        >
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Pending Orders</span>
                <x-admin.badge :variant="$showDemoPreview || $metrics['pending_count'] > 0 ? 'preparing' : 'neutral'">
                    {{ $showDemoPreview ? '18 In Queue' : $metrics['pending_count'].' In Queue' }}
                </x-admin.badge>
            </div>
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Ready for Dispatch</span>
                <span class="font-data-mono font-semibold text-secondary">
                    {{ $showDemoPreview ? '12 Batches' : $metrics['ready_for_dispatch_count'] }}
                </span>
            </div>
        </x-admin.stat-card>

        <!-- 3. Ready for Dispatch & Delivered Orders -->
        <x-admin.stat-card
            label="Delivered Orders"
            :value="$showDemoPreview ? '59' : (string) $metrics['delivered_count']"
            :unit="$showDemoPreview ? 'Delivered' : 'In Period'"
            :caption="$showDemoPreview ? 'Sample regional dispatch completions' : 'Delivered within the selected period'"
            :badge="$showDemoPreview ? 'Demo Sample' : $metrics['in_transit_count'].' In Transit'"
            :badge-variant="$showDemoPreview ? 'delivered' : ($metrics['in_transit_count'] > 0 ? 'ready' : 'neutral')"
            class="min-h-[11.5rem]"
        >
            <div class="grid grid-cols-2 gap-2 text-center">
                <div class="bg-surface-container-lowest border border-border-subtle p-2 rounded-lg">
                    <span class="block font-headline-md font-bold text-primary font-data-mono">
                        {{ $showDemoPreview ? '12' : $metrics['ready_for_dispatch_count'] }}
                    </span>
                    <span class="text-[11px] text-outline uppercase font-semibold">Ready Dispatch</span>
                </div>
                <div class="bg-surface-container-lowest border border-border-subtle p-2 rounded-lg">
                    <span class="block font-headline-md font-bold text-primary font-data-mono">
                        {{ $showDemoPreview ? '26' : $metrics['in_transit_count'] }}
                    </span>
                    <span class="text-[11px] text-outline uppercase font-semibold">In Transit</span>
                </div>
            </div>
        </x-admin.stat-card>

        <!-- 4. Total Customers & Low Stock Products -->
        <x-admin.stat-card
            label="Total Customers"
            :value="$showDemoPreview ? '14,890' : number_format($metrics['customers_count'])"
            :caption="$showDemoPreview ? 'Sample registered patron count' : 'Active customer profiles on file'"
            :badge="$showDemoPreview ? 'Demo Sample' : $metrics['low_stock_count'].' Low Stock'"
            :badge-variant="$showDemoPreview ? 'new' : ($metrics['low_stock_count'] > 0 ? 'danger' : 'neutral')"
            class="min-h-[11.5rem]"
        >
            <div class="flex justify-between items-center text-body-sm">
                <span class="text-on-surface-variant">Low Stock Products</span>
                <x-admin.badge :variant="$showDemoPreview || $metrics['low_stock_count'] > 0 ? 'danger' : 'neutral'">
                    {{ $showDemoPreview ? '4 Alerts (Demo)' : $metrics['low_stock_count'].' Alerts' }}
                </x-admin.badge>
            </div>
            @if ($canViewFinancial)
                <div class="flex justify-between items-center text-body-sm">
                    <span class="text-on-surface-variant">Monthly Revenue</span>
                    <span class="font-data-mono font-semibold text-primary">
                        {{ $showDemoPreview ? '₹38.42 L' : $money->formatPaiseCompact($metrics['monthly_revenue_paise'] ?? 0) }}
                    </span>
                </div>
            @else
                <div class="flex justify-between items-center text-body-sm">
                    <span class="text-on-surface-variant">Active Riders</span>
                    <span class="font-data-mono font-semibold text-primary">
                        {{ $metrics['active_partners_count'] }}
                    </span>
                </div>
            @endif
        </x-admin.stat-card>
    </div>

    <!-- Analytics Row 1: Revenue Overview + Sales Source -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="{{ $canViewFinancial ? 'lg:col-span-8' : 'lg:col-span-12' }} bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card flex flex-col justify-between space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[22px]">bar_chart</span>
                        <h2 class="font-headline-md text-primary font-bold">
                            {{ $canViewFinancial ? 'Revenue & Order Overview' : 'Order Volume Overview' }}
                        </h2>
                    </div>
                    <p class="font-body-sm text-outline mt-0.5">
                        {{ $metrics['period_label'] }} — {{ $canViewFinancial ? 'revenue (net) and order volume.' : 'order volume.' }}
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
                <div class="relative w-full h-64 pt-4" wire:key="chart-demo-{{ $chartView }}">
                    <svg class="w-full h-full overflow-visible" preserveAspectRatio="none" viewBox="0 0 720 220" aria-label="Sample revenue and order overview visualization">
                        <defs>
                            <linearGradient id="naatiRevenueAreaGradDemo" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="var(--nb-brand-secondary)" stop-opacity="0.22"></stop>
                                <stop offset="100%" stop-color="var(--nb-brand-secondary)" stop-opacity="0.00"></stop>
                            </linearGradient>
                        </defs>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="20" y2="20"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="70" y2="70"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="120" y2="120"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="720" y1="170" y2="170"></line>
                        <path d="M 30,150 C 90,140 150,110 210,120 C 270,130 330,80 390,95 C 450,110 510,60 570,75 C 630,90 690,110 710,105 L 710,190 L 30,190 Z" fill="url(#naatiRevenueAreaGradDemo)"></path>
                        <path d="M 30,150 C 90,140 150,110 210,120 C 270,130 330,80 390,95 C 450,110 510,60 570,75 C 630,90 690,110 710,105" fill="none" stroke="var(--nb-brand-on-primary-container)" stroke-dasharray="3,3" stroke-width="2"></path>
                        @foreach ([48 => [100, 90, 70, 30], 138 => [70, 120, 32, 38], 228 => [55, 135, 24, 31], 318 => [110, 80, 90, 20], 408 => [130, 60, 115, 15], 498 => [90, 100, 65, 25], 588 => [60, 130, 28, 32], 678 => [135, 55, 120, 15]] as $x => [$y1, $h1, $y2, $h2])
                            <rect height="{{ $h1 }}" rx="4" width="22" x="{{ $x }}" y="{{ $y1 }}" style="fill: var(--nb-brand-primary-container); fill-opacity: 0.18;"></rect>
                            <rect height="{{ $h2 }}" rx="4" width="22" x="{{ $x }}" y="{{ $y2 }}" style="fill: var(--nb-brand-secondary);"></rect>
                        @endforeach
                    </svg>
                    <div class="absolute top-2 left-6 sm:left-40 bg-primary text-on-primary px-2.5 py-1 rounded-md shadow-card text-label-sm font-data-mono flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-tertiary-fixed"></span>
                        Demo Preview ({{ ucfirst($chartView) }})
                    </div>
                </div>
            @else
                <div class="relative w-full h-64 pt-4" wire:key="chart-live-{{ $chartView }}-{{ $dateRange }}-{{ $financialYear }}">
                    <svg class="w-full h-full overflow-visible" preserveAspectRatio="none" viewBox="0 0 {{ $liveChart['width'] }} 220" role="img" aria-label="Revenue and order overview chart">
                        <defs>
                            <linearGradient id="naatiRevenueAreaGradLive" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="var(--nb-brand-secondary)" stop-opacity="0.24"></stop>
                                <stop offset="100%" stop-color="var(--nb-brand-secondary)" stop-opacity="0.00"></stop>
                            </linearGradient>
                        </defs>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="20" y2="20"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="70" y2="70"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="120" y2="120"></line>
                        <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="170" y2="170"></line>

                        @foreach ($liveChart['columns'] as $column)
                            @if ($column['order_h'] > 0)
                                <g>
                                    <title>{{ $column['label'] }}: {{ $column['orders'] ?? '' }} orders</title>
                                    <rect
                                        x="{{ number_format($column['x'], 2, '.', '') }}"
                                        y="{{ number_format($column['order_y'], 2, '.', '') }}"
                                        width="{{ number_format($liveChart['column_width'], 2, '.', '') }}"
                                        height="{{ number_format($column['order_h'], 2, '.', '') }}"
                                        rx="4"
                                        style="fill: {{ $canViewFinancial ? 'var(--nb-brand-primary-container)' : 'var(--nb-brand-secondary)' }}; fill-opacity: {{ $canViewFinancial ? '0.16' : '0.85' }};"
                                    ></rect>
                                    @if (! $canViewFinancial && ($column['orders'] ?? 0) > 0)
                                        <text
                                            x="{{ number_format($column['x'] + ($liveChart['column_width'] / 2), 2, '.', '') }}"
                                            y="{{ number_format(max(12, $column['order_y'] - 5), 2, '.', '') }}"
                                            text-anchor="middle"
                                            style="fill: var(--nb-brand-primary); font-size: 10px; font-weight: 600; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;"
                                        >{{ $column['orders'] }}</text>
                                    @endif
                                </g>
                            @endif
                        @endforeach

                        @if ($liveChart['area_path'] !== '')
                            <path d="{{ $liveChart['area_path'] }}" fill="url(#naatiRevenueAreaGradLive)"></path>
                        @endif
                        @if ($liveChart['line_path'] !== '')
                            <path d="{{ $liveChart['line_path'] }}" fill="none" stroke="var(--nb-brand-on-primary-container)" stroke-dasharray="3,3" stroke-width="2"></path>
                        @endif

                        @foreach ($liveChart['columns'] as $column)
                            @if ($column['rev_h'] > 0)
                                <rect
                                    x="{{ number_format($column['x'], 2, '.', '') }}"
                                    y="{{ number_format($column['rev_y'], 2, '.', '') }}"
                                    width="{{ number_format($liveChart['column_width'], 2, '.', '') }}"
                                    height="{{ number_format($column['rev_h'], 2, '.', '') }}"
                                    rx="4"
                                    style="fill: var(--nb-brand-secondary); fill-opacity: 0.92;"
                                ></rect>
                            @endif
                        @endforeach

                        @foreach ($liveChart['axis_labels'] as $axisLabel)
                            <text
                                x="{{ number_format($axisLabel['x'], 2, '.', '') }}"
                                y="214"
                                text-anchor="middle"
                                style="fill: var(--nb-outline, #6b7c72); font-size: 10px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;"
                            >{{ $axisLabel['text'] }}</text>
                        @endforeach
                    </svg>

                    @unless ($liveChart['has_activity'])
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div class="rounded-lg bg-surface-container-lowest/90 border border-border-subtle px-3 py-2 text-center shadow-card">
                                <p class="font-title-sm text-primary font-semibold">
                                    No {{ $chartView === 'hourly' ? 'hourly' : 'period' }} activity to plot
                                </p>
                                <p class="font-body-sm text-outline mt-0.5">
                                    All {{ count($liveChart['columns']) }} {{ $chartView === 'hourly' ? 'hours' : 'buckets' }} remain at zero for this chart view.
                                </p>
                            </div>
                        </div>
                    @endunless
                </div>
            @endif

            <div class="pt-1 flex flex-col sm:flex-row sm:items-center justify-between text-body-sm text-outline gap-2 border-t border-border-subtle/60">
                <div class="flex items-center flex-wrap gap-4">
                    @if ($canViewFinancial)
                        <span class="inline-flex items-center gap-1.5">
                            <span class="w-3 h-3 rounded" style="background: var(--nb-brand-secondary);"></span>
                            <span class="text-on-surface font-medium">Revenue Trend</span>
                        </span>
                    @endif
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded" style="background: var(--nb-brand-primary-container); opacity: 0.28;"></span>
                        <span class="text-on-surface font-medium">Order Volume</span>
                    </span>
                </div>
                @if ($canViewFinancial)
                    <span class="font-data-mono text-label-sm text-secondary font-semibold">
                        Scope: {{ $metrics['fy_label'] }}
                    </span>
                @endif
            </div>
        </div>

        @if ($canViewFinancial)
        <!-- Sales Source Distribution -->
        <div class="lg:col-span-4 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card flex flex-col justify-between space-y-4">
            <div>
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[22px]">pie_chart</span>
                        <h2 class="font-headline-md text-primary font-bold">Sales Sources</h2>
                    </div>
                    <x-admin.badge :variant="$showDemoPreview ? 'new' : 'neutral'">
                        {{ $showDemoPreview ? '104 DEMO' : $metrics['orders_count'].' TOTAL' }}
                    </x-admin.badge>
                </div>
                <p class="font-body-sm text-outline mt-0.5">
                    {{ $showDemoPreview ? 'Omni-channel split across retail & assisted channels.' : 'Channel mix from attributed order sources.' }}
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
                    : collect($metrics['sales_sources'])->map(fn ($channel) => [
                        'label' => $channel['label'].($channel['supported'] ? '' : ' (unsupported)'),
                        'icon' => $channel['icon'],
                        'pct' => $channel['pct'],
                        'amount' => $channel['supported']
                            ? ($channel['orders'] > 0 ? $money->formatPaise($channel['revenue_paise']) : '—')
                            : 'N/A',
                        'bar' => $channel['bar'],
                    ])->all();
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
                            <div class="{{ $channel['bar'] }} h-2 rounded-full transition-all duration-300" style="width: {{ min(100, $channel['pct']) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="p-3 bg-surface-container-low rounded-lg flex items-center justify-between text-body-sm">
                <span class="text-on-surface-variant">Channel Telemetry</span>
                <span class="font-data-mono font-semibold text-secondary">
                    @if ($showDemoPreview)
                        WhatsApp Lead (Demo)
                    @else
                        @php
                            $lead = collect($metrics['sales_sources'])->sortByDesc('orders')->first();
                        @endphp
                        {{ ($lead && $lead['orders'] > 0) ? $lead['label'] : 'No attributed orders' }}
                    @endif
                </span>
            </div>
        </div>
        @endif
    </div>

    <!-- Analytics Row 2: Top-Selling Products & Delivery Performance -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-8 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-secondary text-[22px]">eco</span>
                    <div>
                        <h2 class="font-headline-md text-primary font-bold">Top-Selling Farm Fresh Produce</h2>
                        <p class="font-body-sm text-outline">{{ $canViewFinancial ? 'Ranked by paid product/basket line sales' : 'Top ordered produce' }} in {{ $metrics['period_label'] }}.</p>
                    </div>
                </div>
                <x-admin.badge :variant="$showDemoPreview ? 'warning' : 'neutral'">
                    {{ $showDemoPreview ? 'Demo Catalogue' : $metrics['period_label'] }}
                </x-admin.badge>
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
            @elseif (count($metrics['top_products']) === 0)
                <div class="rounded-xl border border-dashed border-outline-variant bg-surface-container-low/40 py-4">
                    <x-admin.empty-state
                        icon="spa"
                        title="No Product Velocity Data Yet"
                        description="Non-cancelled order lines with product identity in this period will rank here by net sales."
                    />
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    @foreach ($metrics['top_products'] as $product)
                        <div class="p-3.5 rounded-xl bg-surface-container-low border border-border-subtle/70 flex flex-col justify-between gap-3" wire:key="top-product-{{ $product['rank'] }}">
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-secondary/15 text-secondary uppercase font-data-mono">Rank #{{ $product['rank'] }}</span>
                                    @if (! empty($product['image_url']))
                                        <img
                                            src="{{ $product['image_url'] }}"
                                            alt=""
                                            class="h-8 w-8 rounded-md object-cover border border-border-subtle"
                                            onerror="this.style.display='none'; if (this.nextElementSibling) this.nextElementSibling.classList.remove('hidden');"
                                        />
                                        <span class="hidden h-8 w-8 rounded-md bg-surface-container flex items-center justify-center text-secondary">
                                            <span class="material-symbols-outlined text-[18px]">{{ $product['icon'] }}</span>
                                        </span>
                                    @else
                                        <span class="h-8 w-8 rounded-md bg-surface-container flex items-center justify-center text-secondary">
                                            <span class="material-symbols-outlined text-[18px]">{{ $product['icon'] }}</span>
                                        </span>
                                    @endif
                                </div>
                                <h3 class="font-title-sm text-body-md text-primary font-bold">{{ $product['name'] }}</h3>
                                <p class="text-body-sm text-outline">{{ $product['origin'] }}</p>
                            </div>
                            <div class="space-y-1">
                                <div class="flex items-baseline justify-between font-data-mono text-body-sm gap-2">
                                    <span class="text-on-surface-variant">{{ $product['vol'] }}</span>
                                    @if ($canViewFinancial && $product['val'] !== null)
                                        <span class="font-bold text-primary">{{ $product['val'] }}</span>
                                    @endif
                                </div>
                                @if ($canViewFinancial)
                                    <div class="w-full bg-surface-container-highest rounded-full h-1.5">
                                        <div class="bg-secondary h-1.5 rounded-full" style="width: {{ $product['pct'] }}%"></div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="lg:col-span-4 bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-secondary text-[22px]">local_shipping</span>
                    <h2 class="font-headline-md text-primary font-bold">Delivery Performance</h2>
                </div>
                <x-admin.badge :variant="$showDemoPreview ? 'ready' : 'neutral'">
                    {{ $showDemoPreview ? '98.4% SLA (Demo)' : 'Live Counts' }}
                </x-admin.badge>
            </div>

            <div class="space-y-3">
                <div class="p-3 rounded-xl bg-surface-container-low flex items-center justify-between gap-3">
                    <span class="font-body-sm text-on-surface-variant">On-Time Wave Completion</span>
                    @if ($showDemoPreview)
                        <span class="font-data-mono font-bold text-primary">98.4%</span>
                    @else
                        <x-admin.badge variant="neutral">Unavailable</x-admin.badge>
                    @endif
                </div>
                <div class="p-3 rounded-xl bg-surface-container-low flex items-center justify-between gap-3">
                    <span class="font-body-sm text-on-surface-variant">Active Delivery Partners</span>
                    <span class="font-data-mono font-bold text-primary">
                        {{ $showDemoPreview ? '14 Riders' : $metrics['active_partners_count'].' Available' }}
                    </span>
                </div>
                <div class="p-3 rounded-xl bg-surface-container-low flex items-center justify-between gap-3">
                    <span class="font-body-sm text-on-surface-variant">Failed / Returned Runs</span>
                    <span class="font-data-mono font-bold text-secondary">
                        {{ $showDemoPreview ? '0' : $metrics['failed_delivery_count'] }}
                    </span>
                </div>
            </div>

            <p class="font-body-sm text-outline">
                {{ $showDemoPreview
                    ? 'Sample SLA telemetry for layout preview only.'
                    : 'On-time SLA needs a promised-vs-actual delivery pair. Partner and failure counts are live.' }}
            </p>
        </div>
    </div>

    <!-- Operational Action Center -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        <div class="xl:col-span-8 bg-card rounded-card border border-card-border shadow-card overflow-hidden">
            <div class="p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-border-subtle bg-surface-container-low/40">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-secondary text-[22px]">receipt_long</span>
                        <h2 class="font-headline-md text-primary font-bold">Recent Orders</h2>
                    </div>
                    <p class="font-body-sm text-outline mt-0.5">
                        {{ $showDemoPreview
                            ? 'Demonstration order table layout with sample fulfillment states.'
                            : 'Latest placed orders across storefront and admin channels.' }}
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

            @php
                $liveOrders = $showDemoPreview ? $demoOrders : $metrics['recent_orders'];
            @endphp

            @if (count($liveOrders) > 0)
                <x-admin.table :headers="$canViewFinancial ? [
                    'Order ID',
                    'Customer',
                    'Source',
                    ['label' => 'Amount', 'class' => 'text-right'],
                    'Payment',
                    'Fulfillment',
                    ['label' => 'Action', 'class' => 'text-center'],
                ] : [
                    'Order ID',
                    'Customer',
                    'Source',
                    'Payment',
                    'Fulfillment',
                    ['label' => 'Action', 'class' => 'text-center'],
                ]">
                    @foreach ($liveOrders as $order)
                        <tr wire:key="order-row-{{ $order['id'] }}" class="hover:bg-surface transition-colors h-11">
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
                            @if ($canViewFinancial)
                                <td class="py-2.5 px-3 text-right font-data-mono font-bold text-primary whitespace-nowrap">
                                    {{ $order['amount'] }}
                                </td>
                            @endif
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
                                @if (! empty($order['url']))
                                    <x-admin.button
                                        variant="secondary"
                                        size="xs"
                                        :href="$order['url']"
                                    >
                                        {{ $order['action'] }}
                                    </x-admin.button>
                                @else
                                    <x-admin.button
                                        variant="secondary"
                                        size="xs"
                                        @click="$dispatch('naati-toast', { type: 'info', title: 'Demo Action', message: 'Order dispatch workflow opens from the Orders module.' })"
                                    >
                                        {{ $order['action'] }}
                                    </x-admin.button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                <x-admin.pagination :summary="'Showing '.count($liveOrders).($showDemoPreview ? ' demonstration rows (sample preview)' : ' recent orders')">
                    @if ($showDemoPreview)
                        <x-admin.badge variant="warning">Demo Only</x-admin.badge>
                    @endif
                </x-admin.pagination>
            @else
                <div class="py-6">
                    <x-admin.empty-state
                        icon="receipt_long"
                        title="No Recent Orders"
                        description="Placed orders will stream here. Use Demo Layout Preview to inspect the table layout."
                    >
                        <x-admin.button variant="outline" size="sm" icon="preview" wire:click="toggleDemoPreview">
                            Preview Table Layout
                        </x-admin.button>
                    </x-admin.empty-state>
                </div>
                <x-admin.pagination summary="Showing 0 of 0 orders" />
            @endif
        </div>

        <div class="xl:col-span-4 space-y-5">
            <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-warning-text text-[22px]">notification_important</span>
                        <h2 class="font-headline-md text-primary font-bold">Important Alerts</h2>
                        @if (auth()->user()?->can('subscriptions.manage'))
                            @php
                                $subWaitingCount = \App\Models\SubscriptionPackResult::query()
                                    ->where('status', \App\Enums\SubscriptionPackResultStatus::WaitingForStock->value)
                                    ->whereHas('pack', fn ($q) => $q->whereDate('delivery_date', '>=', \Carbon\CarbonImmutable::now('Asia/Kolkata')->toDateString()))
                                    ->count();
                                $subUnassignedCount = \App\Models\Subscription::query()
                                    ->whereNull('local_store_id')
                                    ->whereIn('status', ['upcoming', 'active', 'paused'])
                                    ->count();
                                $subTodayOps = app(\App\Services\SubscriptionOpsService::class)->dayStats(\Carbon\CarbonImmutable::now('Asia/Kolkata'));
                            @endphp
                            @if ($subTodayOps['not_created'] > 0 || $subTodayOps['generation_failed'] > 0)
                                <a href="{{ route('admin.orders.index') }}" class="mt-2 flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900" data-testid="dashboard-sub-orders-missing-alert">
                                    <span>{{ $subTodayOps['not_created'] }} subscription {{ $subTodayOps['not_created'] === 1 ? 'order' : 'orders' }} for today {{ $subTodayOps['not_created'] === 1 ? 'is' : 'are' }} not created ({{ $subTodayOps['generation_failed'] }} failed)</span>
                                    <span>Retry →</span>
                                </a>
                            @endif
                            @if ($subWaitingCount > 0)
                                <a href="{{ route('admin.subscriptions.packs.index') }}" class="mt-2 flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900">
                                    <span>Subscription orders waiting for stock ({{ $subWaitingCount }})</span>
                                    <span>View packs →</span>
                                </a>
                            @endif
                            @if ($subUnassignedCount > 0)
                                <a href="{{ route('admin.subscriptions.index', ['store' => 'unassigned']) }}" class="mt-2 flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900">
                                    <span>Subscriptions without a store ({{ $subUnassignedCount }})</span>
                                    <span>Assign →</span>
                                </a>
                            @endif
                        @endif
                    </div>
                    <x-admin.badge :variant="$showDemoPreview || count($metrics['alerts']) > 0 ? 'warning' : 'neutral'">
                        {{ $showDemoPreview ? '2 Sample Alerts' : count($metrics['alerts']).' Active' }}
                    </x-admin.badge>
                </div>

                @if ($showDemoPreview)
                    <div class="space-y-3">
                        <x-admin.alert type="warning" title="Demo: Orders Awaiting Partner Assignment">
                            <p>Sample morning delivery window alert for regional fleet routing.</p>
                        </x-admin.alert>
                        <x-admin.alert type="error" title="Demo: Low Stock Threshold Alert">
                            Sample perishable inventory alert triggered when stock falls below cool-room threshold.
                        </x-admin.alert>
                    </div>
                @elseif (count($metrics['alerts']) === 0)
                    <x-admin.empty-state
                        icon="verified"
                        title="No Active Operational Alerts"
                        description="Unassigned ready orders and low-stock threshold warnings will surface here."
                    />
                @else
                    <div class="space-y-3">
                        @foreach ($metrics['alerts'] as $alert)
                            <x-admin.alert :type="$alert['type']" :title="$alert['title']">
                                <p>{{ $alert['body'] }}</p>
                            </x-admin.alert>
                        @endforeach
                    </div>
                @endif
            </div>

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
                    </div>
                @elseif (count($metrics['upcoming_waves']) === 0)
                    <x-admin.empty-state
                        icon="local_shipping"
                        title="No Scheduled Waves Yet"
                        description="Orders with scheduled delivery dates for today and tomorrow will appear here by slot."
                    />
                @else
                    <div class="relative pl-6 space-y-4 before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-surface-container-highest">
                        @foreach ($metrics['upcoming_waves'] as $wave)
                            <div class="relative space-y-1" wire:key="wave-{{ $wave['label'] }}">
                                <span class="absolute -left-[22px] top-1.5 w-3 h-3 rounded-full bg-secondary ring-4 ring-surface-container-low"></span>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-title-sm text-body-md font-bold text-primary">{{ $wave['label'] }}</span>
                                    <x-admin.badge variant="ready">{{ $wave['count'] }}</x-admin.badge>
                                </div>
                                <p class="font-body-sm text-outline">Scheduled delivery slot grouping.</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <x-admin.confirm-dialog
        name="confirm-demo-dispatch"
        title="Fleet Assignment Preview"
        message="This confirmation dialog demonstrates reusable destructive/operational confirmation flows for dispatch actions."
        confirm-label="Acknowledge"
        variant="primary"
    />
</div>
