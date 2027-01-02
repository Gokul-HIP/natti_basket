<div class="space-y-6">
    <!-- Welcome & Period Filter -->
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="font-label-sm uppercase tracking-wider text-secondary font-bold">Delivery Partner Workspace</p>
            <h1 class="font-headline-lg text-primary font-bold mt-1">{{ $greeting }}</h1>
            <p class="font-body-md text-outline mt-1">{{ $todayFormatted }} · Showing only your assigned deliveries.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <select
                wire:model.live="dateRange"
                aria-label="Dashboard date range"
                class="rounded-control border border-input-border bg-card px-3 py-2 font-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-2 focus:ring-input-focus/15"
            >
                @foreach ($dateRangeOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>

            <x-admin.button wire:click="refreshSnapshot" variant="secondary" size="sm" icon="refresh">
                Refresh
            </x-admin.button>
        </div>
    </div>

    <!-- Partner KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <x-admin.card class="p-4">
            <p class="font-label-sm text-outline uppercase tracking-wide">Assigned to me</p>
            <p class="font-headline-md text-primary font-bold mt-2">{{ $partnerMetrics['stats']['assigned'] }}</p>
            <p class="font-body-sm text-outline mt-1">{{ $partnerMetrics['period_label'] }}</p>
        </x-admin.card>

        <x-admin.card class="p-4">
            <p class="font-label-sm text-outline uppercase tracking-wide">Delivered</p>
            <p class="font-headline-md text-primary font-bold mt-2">{{ $partnerMetrics['stats']['delivered'] }}</p>
            <p class="font-body-sm text-outline mt-1">{{ $partnerMetrics['period_label'] }}</p>
        </x-admin.card>

        <x-admin.card class="p-4">
            <p class="font-label-sm text-outline uppercase tracking-wide">Pending / Ready for pickup</p>
            <p class="font-headline-md text-primary font-bold mt-2">{{ $partnerMetrics['stats']['pending_pickup'] }}</p>
            <p class="font-body-sm text-outline mt-1">Awaiting dispatch</p>
        </x-admin.card>

        <x-admin.card class="p-4">
            <p class="font-label-sm text-outline uppercase tracking-wide">In transit</p>
            <p class="font-headline-md text-primary font-bold mt-2">{{ $partnerMetrics['stats']['in_transit'] }}</p>
            <p class="font-body-sm text-outline mt-1">Out for delivery</p>
        </x-admin.card>

        <x-admin.card class="p-4">
            <p class="font-label-sm text-outline uppercase tracking-wide">Failed / Returned</p>
            <p class="font-headline-md text-primary font-bold mt-2">{{ $partnerMetrics['stats']['failed_returned'] }}</p>
            <p class="font-body-sm text-outline mt-1">Needs attention</p>
        </x-admin.card>
    </div>

    <!-- Order Volume Overview & Important Alerts -->
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 bg-card rounded-2xl border border-border-subtle p-5 shadow-card">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="font-headline-md text-primary font-bold">Order Volume Overview</h2>
                    <p class="font-body-sm text-outline mt-0.5">{{ $partnerMetrics['period_label'] }} — your assigned deliveries.</p>
                </div>

                <div class="inline-flex rounded-lg bg-surface-container-low p-1 border border-border-subtle">
                    @foreach (['hourly' => 'Hourly Waves', 'daily' => 'Daily Totals', 'weekly' => '7-Day Trend'] as $tabKey => $tabLabel)
                        <button
                            type="button"
                            wire:click="setChartView('{{ $tabKey }}')"
                            class="px-3 py-1.5 rounded-md text-xs font-semibold transition-colors cursor-pointer {{ $chartView === $tabKey ? 'bg-primary text-on-primary' : 'text-on-surface-variant hover:text-primary' }}"
                        >
                            {{ $tabLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="relative w-full h-64 pt-4" wire:key="partner-chart-{{ $chartView }}-{{ $dateRange }}">
                <svg class="w-full h-full overflow-visible" preserveAspectRatio="none" viewBox="0 0 {{ $liveChart['width'] }} 220" role="img" aria-label="Partner order volume chart">
                    <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="20" y2="20"></line>
                    <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="70" y2="70"></line>
                    <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="120" y2="120"></line>
                    <line stroke="var(--nb-surface-container)" stroke-dasharray="4,4" stroke-width="1" x1="0" x2="{{ $liveChart['width'] }}" y1="170" y2="170"></line>

                    @foreach ($liveChart['columns'] as $column)
                        @if ($column['order_h'] > 0)
                            <g>
                                <title>{{ $column['label'] }}: {{ $column['orders'] ?? 0 }} orders</title>
                                <rect
                                    x="{{ number_format($column['x'], 2, '.', '') }}"
                                    y="{{ number_format($column['order_y'], 2, '.', '') }}"
                                    width="{{ number_format($liveChart['column_width'], 2, '.', '') }}"
                                    height="{{ number_format($column['order_h'], 2, '.', '') }}"
                                    rx="4"
                                    style="fill: var(--nb-brand-secondary); fill-opacity: 0.85;"
                                ></rect>
                                @if (($column['orders'] ?? 0) > 0)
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
                            <p class="font-title-sm text-primary font-semibold">No {{ $chartView === 'hourly' ? 'hourly' : 'period' }} activity to plot</p>
                            <p class="font-body-sm text-outline mt-0.5">No deliveries assigned in this window yet.</p>
                        </div>
                    </div>
                @endunless
            </div>
        </div>

        <x-admin.card>
            <div class="flex items-center justify-between gap-2 mb-4">
                <h2 class="font-headline-md text-primary font-bold">Important Alerts</h2>
                <x-admin.badge variant="{{ count($partnerMetrics['alerts']) > 0 ? 'warning' : 'neutral' }}">
                    {{ count($partnerMetrics['alerts']) }}
                </x-admin.badge>
            </div>

            @if ($partnerMetrics['alerts'] === [])
                <p class="font-body-sm text-outline">You're all caught up — no pending alerts.</p>
            @else
                <ul class="space-y-2.5">
                    @foreach ($partnerMetrics['alerts'] as $alert)
                        <li>
                            <a href="{{ $alert['url'] }}" class="flex items-start gap-2.5 rounded-xl border border-border-subtle p-3 hover:bg-surface-container-low transition-colors">
                                <span class="material-symbols-outlined text-[18px] mt-0.5 {{ $alert['tone'] === 'error' ? 'text-error' : ($alert['tone'] === 'warning' ? 'text-amber-600' : 'text-secondary') }}">{{ $alert['icon'] }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-title-sm text-body-sm font-semibold text-primary">{{ $alert['title'] }}</p>
                                    <p class="font-body-sm text-outline mt-0.5">{{ $alert['message'] }}</p>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>
    </div>

    <!-- Recent Orders -->
    <x-admin.card>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <h2 class="font-headline-md text-primary font-bold">Recent Orders</h2>
            <input
                type="search"
                wire:model.live.debounce.300ms="orderSearch"
                placeholder="Filter by order code, area, or pincode..."
                class="w-full sm:w-72 rounded-control border border-input-border bg-dashboard px-3 py-1.5 font-body-sm text-input-text placeholder:text-input-placeholder focus:border-input-focus focus:bg-input-bg focus:outline-none focus:ring-2 focus:ring-input-focus/15"
            />
        </div>

        @if ($partnerMetrics['recent_orders'] === [])
            <p class="font-body-sm text-outline py-4">No assigned orders match your filter.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border-subtle text-xs uppercase text-outline">
                        <tr>
                            <th class="py-2 pr-4">Order</th>
                            <th class="py-2 pr-4">Area / Pincode</th>
                            <th class="py-2 pr-4">Slot</th>
                            <th class="py-2 pr-4">Items</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-subtle">
                        @foreach ($partnerMetrics['recent_orders'] as $row)
                            <tr>
                                <td class="py-3 pr-4 font-semibold text-primary whitespace-nowrap">
                                    {{ $row['order_code'] }}
                                    @if ($row['is_subscription'])
                                        <span class="ml-1.5"><x-admin.badge variant="info">Subscription</x-admin.badge></span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-on-surface-variant">
                                    <span class="inline-flex items-center gap-1">
                                        @if (! empty($row['has_exact_pin']))
                                            <span class="material-symbols-outlined text-[16px] text-secondary" title="Exact pin from customer" aria-label="Exact pin from customer">location_on</span>
                                        @endif
                                        <span>{{ $row['location'] }}</span>
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-on-surface-variant whitespace-nowrap">{{ $row['slot'] }}</td>
                                <td class="py-3 pr-4 text-on-surface-variant">{{ $row['item_count'] }}</td>
                                <td class="py-3 pr-4">
                                    <x-admin.badge :variant="$row['status_variant']">{{ $row['status_label'] }}</x-admin.badge>
                                </td>
                                <td class="py-3 text-right">
                                    <x-admin.button href="{{ $row['url'] }}" variant="secondary" size="sm">View</x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>

    <!-- Delivery Performance & Upcoming Deliveries -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-admin.card title="Delivery Performance">
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div class="rounded-xl bg-surface-container-low p-3.5 border border-border-subtle/70">
                    <p class="font-body-sm text-outline">Completed deliveries</p>
                    <p class="font-headline-md text-primary font-bold mt-1">{{ $partnerMetrics['performance']['completed'] }}</p>
                </div>
                <div class="rounded-xl bg-surface-container-low p-3.5 border border-border-subtle/70">
                    <p class="font-body-sm text-outline">On-time rate</p>
                    <p class="font-title-sm text-primary font-semibold mt-2">{{ $partnerMetrics['performance']['on_time_label'] }}</p>
                </div>
                <div class="rounded-xl bg-surface-container-low p-3.5 border border-border-subtle/70">
                    <p class="font-body-sm text-outline">Failed / Returned runs</p>
                    <p class="font-headline-md text-primary font-bold mt-1">{{ $partnerMetrics['performance']['failed_returned'] }}</p>
                </div>
                <div class="rounded-xl bg-surface-container-low p-3.5 border border-border-subtle/70">
                    <p class="font-body-sm text-outline">Today's remaining deliveries</p>
                    <p class="font-headline-md text-primary font-bold mt-1">{{ $partnerMetrics['performance']['today_remaining'] }}</p>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card title="Upcoming Deliveries">
            @if ($partnerMetrics['upcoming'] === [])
                <p class="font-body-sm text-outline">No upcoming deliveries scheduled.</p>
            @else
                <ul class="divide-y divide-border-subtle text-sm">
                    @foreach ($partnerMetrics['upcoming'] as $group)
                        <li class="flex items-center justify-between py-2.5 gap-3">
                            <div>
                                <p class="font-semibold text-primary">{{ $group['date_label'] }}</p>
                                <p class="font-body-sm text-outline">
                                    {{ $group['slot_label'] }}@if ($group['slot_window'] !== '') ({{ $group['slot_window'] }})@endif
                                </p>
                            </div>
                            <x-admin.badge variant="neutral">{{ $group['count'] }} {{ $group['count'] === 1 ? 'order' : 'orders' }}</x-admin.badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>
    </div>
</div>
