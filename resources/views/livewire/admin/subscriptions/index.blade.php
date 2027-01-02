<div
    class="space-y-6"
    data-testid="admin-subscriptions-index"
    x-data="{
        settingsOpen: {{ $openSettingsOnLoad ? 'true' : 'false' }},
        lastTrigger: null,
        openSettings(el) {
            this.lastTrigger = el || document.activeElement;
            this.settingsOpen = true;
            document.body.style.overflow = 'hidden';
            this.$nextTick(() => {
                if (this.$refs.closeSettingsBtn) this.$refs.closeSettingsBtn.focus();
            });
        },
        closeSettings() {
            this.settingsOpen = false;
            document.body.style.overflow = '';
            if (this.lastTrigger && typeof this.lastTrigger.focus === 'function') {
                this.lastTrigger.focus();
            }
        },
        init() {
            if (this.settingsOpen) {
                document.body.style.overflow = 'hidden';
            }
        }
    }"
    @keydown.escape.window="if (settingsOpen) closeSettings()"
>
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-headline-lg text-primary">Subscriptions</h1>
                @if ($isVisibleToCustomers)
                    <x-admin.badge variant="ready" :dot="true" data-testid="subscriptions-visibility-chip">Visible to customers</x-admin.badge>
                @else
                    <x-admin.badge variant="warning" :dot="true" data-testid="subscriptions-visibility-chip">
                        Not visible: {{ $availabilityIssues[0]['label'] ?? 'Unavailable' }}
                    </x-admin.badge>
                @endif
            </div>
            <p class="mt-0.5 font-body-md text-on-surface-variant">
                Manage daily fresh basket subscriptions, store assignments, and delivery schedules.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-admin.button variant="outline" size="sm" icon="auto_fix_high" wire:click="assignUnassigned" data-testid="subscriptions-assign-unassigned">
                Assign unassigned
            </x-admin.button>
            <x-admin.button variant="outline" size="sm" icon="download" wire:click="exportCsv" data-testid="subscriptions-export-csv">
                Export CSV
            </x-admin.button>
            <x-admin.button variant="primary" size="sm" icon="settings" @click="openSettings($el)" data-testid="subscriptions-open-settings">
                Settings
            </x-admin.button>
        </div>
    </div>

    @if (session('subscriptions_list_status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800">
            {{ session('subscriptions_list_status') }}
        </div>
    @endif

    <x-subscription-today-strip :stats="$todayStats" :date="$todayDate" />

    {{-- Summary cards (click to filter) --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-7" data-testid="subscriptions-summary-cards">
        <button type="button" wire:click="filterCard('live')" class="text-left">
            <x-admin.stat-card label="Live" :value="(string) $summaryCounts['live']" icon="event_repeat" />
        </button>
        <button type="button" wire:click="filterCard('upcoming')" class="text-left">
            <x-admin.stat-card label="Upcoming" :value="(string) $summaryCounts['upcoming']" icon="schedule" />
        </button>
        <button type="button" wire:click="filterCard('active')" class="text-left">
            <x-admin.stat-card label="Active" :value="(string) $summaryCounts['active']" icon="check_circle" />
        </button>
        <button type="button" wire:click="filterCard('paused')" class="text-left">
            <x-admin.stat-card label="Paused" :value="(string) $summaryCounts['paused']" icon="pause_circle" />
        </button>
        <div>
            <x-admin.stat-card
                label="Due tomorrow"
                :value="(string) $dueTomorrow['due']"
                :caption="$dueTomorrow['with_order'].' created · '.$dueTomorrow['without_order'].' pending'"
                icon="local_shipping"
            />
        </div>
        <button type="button" wire:click="filterCard('unassigned')" class="text-left">
            <x-admin.stat-card label="Unassigned" :value="(string) $summaryCounts['unassigned']" icon="storefront" />
        </button>
        <button type="button" wire:click="filterCard('completed_month')" class="text-left">
            <x-admin.stat-card label="Completed (month)" :value="(string) $summaryCounts['completed_month']" icon="task_alt" />
        </button>
    </div>

    {{-- Filters --}}
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-6">
            <div class="xl:col-span-2">
                <x-admin.input wire:model.live.debounce.350ms="search" icon="search" placeholder="Search name, phone, or ID..." aria-label="Search subscriptions" />
            </div>
            <div>
                <x-admin.select wire:model.live="status" :options="$statusOptions" placeholder="All Statuses" aria-label="Filter by status" />
            </div>
            <div>
                <x-admin.select wire:model.live="store" :options="$storeOptions" placeholder="All Stores" aria-label="Filter by store" />
            </div>
            <div>
                <x-admin.select wire:model.live="slot" :options="$slotOptions" placeholder="All Slots" aria-label="Filter by slot" />
            </div>
            <div>
                <x-admin.select wire:model.live="autoRenew" :options="['1' => 'Auto-renew: Yes', '0' => 'Auto-renew: No']" placeholder="Auto-renew: All" aria-label="Filter by auto-renew" />
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-48">
                <x-admin.input wire:model.live.debounce.350ms="area" placeholder="Area / pincode..." aria-label="Filter by area or pincode" />
            </div>
            <input type="date" wire:model.live="dateFrom" aria-label="Start date from" class="rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
            <span class="text-outline text-body-sm">to</span>
            <input type="date" wire:model.live="dateTo" aria-label="Start date to" class="rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
            <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="resetFilters" class="ml-auto">Clear filters</x-admin.button>
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($subscriptions->count() > 0)
            <x-admin.table :headers="['Customer', 'Plan', 'Area / Address', 'Store', 'Dates', 'Progress', 'Status', 'Paid', 'Auto-renew', 'Actions']">
                @foreach ($subscriptions as $sub)
                    @php
                        $area = $sub->address?->areaRecord?->name ?? ($sub->address_snapshot['area'] ?? '');
                        $pincode = $sub->address?->pincode ?? ($sub->address_snapshot['pincode'] ?? '');
                        $line1 = $sub->address?->address_line_1 ?? ($sub->address_snapshot['address_line_1'] ?? '');
                        $extraDays = 0;
                        if ($sub->start_date && $sub->end_date) {
                            $span = (int) $sub->start_date->diffInDays($sub->end_date) + 1;
                            $extraDays = max(0, $span - (int) $sub->plan_days);
                        }
                        $pct = $sub->plan_days > 0 ? min(100, (int) round(($sub->delivered_count / $sub->plan_days) * 100)) : 0;
                        $effectiveSubStatus = app(\App\Services\SubscriptionStatusService::class)->effectiveStatus($sub);
                        $badgeVariant = match ($effectiveSubStatus) {
                            \App\Enums\SubscriptionStatus::Active => 'ready',
                            \App\Enums\SubscriptionStatus::Upcoming => 'info',
                            \App\Enums\SubscriptionStatus::Paused => 'warning',
                            \App\Enums\SubscriptionStatus::Cancelled => 'danger',
                            default => 'neutral',
                        };
                    @endphp
                    <tr wire:key="sub-row-{{ $sub->id }}" class="hover:bg-surface-container-low/40 transition-colors" data-testid="subscription-row">
                        <td class="px-3 py-3">
                            <a href="{{ route('admin.subscriptions.show', $sub->id) }}" class="font-semibold text-primary hover:underline">{{ $sub->customer_name }}</a>
                            <div class="text-body-sm text-outline">
                                <a href="tel:{{ $sub->customer_phone }}" class="hover:underline">{{ $sub->customer_phone }}</a>
                                · #{{ $sub->id }}
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <div class="font-medium text-on-surface">{{ $sub->members }} {{ $sub->members === 1 ? 'member' : 'members' }}</div>
                            <div class="text-body-sm text-outline">{{ $sub->slot?->name ?? '—' }} · {{ $sub->slot?->displayWindow() ?? '—' }}</div>
                        </td>
                        <td class="px-3 py-3">
                            <div class="text-body-sm font-medium text-on-surface">{{ trim($area.($area && $pincode ? ' · ' : '').$pincode) ?: '—' }}</div>
                            <div class="text-body-sm text-outline truncate max-w-[180px]">{{ $line1 }}</div>
                        </td>
                        <td class="px-3 py-3">
                            @if ($sub->localStore)
                                <div class="font-medium text-on-surface">{{ $sub->localStore->name }}</div>
                                <x-admin.badge variant="neutral">{{ $sub->assignment_mode }}</x-admin.badge>
                            @else
                                <div class="flex items-center gap-1.5">
                                    <x-admin.badge variant="warning">Unassigned</x-admin.badge>
                                    <a href="{{ route('admin.subscriptions.show', $sub->id) }}#assign-store" class="text-body-sm font-semibold text-primary underline">Assign</a>
                                </div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-body-sm whitespace-nowrap">
                            <div>{{ $sub->start_date?->format('d M Y') }}</div>
                            <div class="text-outline">
                                {{ $sub->end_date?->format('d M Y') ?? '—' }}
                                @if ($extraDays > 0)
                                    <span class="ml-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800">+{{ $extraDays }} days</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-3 py-3 min-w-[140px]">
                            <div class="text-body-sm font-medium">{{ $sub->delivered_count }} of {{ $sub->plan_days }} delivered</div>
                            <div class="mt-1 h-1.5 w-full rounded-full bg-surface-subtle overflow-hidden">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%"></div>
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <x-admin.badge :variant="$badgeVariant">{{ $effectiveSubStatus->label() }}</x-admin.badge>
                            @if ($effectiveSubStatus === \App\Enums\SubscriptionStatus::Paused)
                                <div class="mt-1"><x-admin.badge variant="warning">Vacation</x-admin.badge></div>
                            @endif
                        </td>
                        <td class="px-3 py-3 font-medium whitespace-nowrap">₹{{ number_format($sub->total_amount_paise / 100, 2) }}</td>
                        <td class="px-3 py-3 text-body-sm">{{ $sub->auto_renew ? 'Yes' : 'No' }}</td>
                        <td class="px-3 py-3">
                            <a href="{{ route('admin.subscriptions.show', $sub->id) }}" class="text-body-sm font-semibold text-primary hover:underline">View</a>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
            <div class="border-t border-border-subtle px-4 py-3">
                {{ $subscriptions->links() }}
            </div>
        @else
            <div class="p-8 text-center">
                <p class="font-medium text-primary">No subscriptions match your filters.</p>
                <p class="mt-1 text-body-sm text-outline">Try clearing filters or wait for new customer subscriptions.</p>
            </div>
        @endif
    </div>

    {{-- Settings Slide-Over Panel (client-side open/close, no server round trip) --}}
    <style>
        @media (prefers-reduced-motion: reduce) {
            .sub-drawer-panel, .sub-drawer-backdrop { transition: none !important; }
        }
        .sub-drawer-grid-2 { display: grid; grid-template-columns: 1fr; gap: 16px; }
        @media (min-width: 640px) { .sub-drawer-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
    <div
        x-show="settingsOpen"
        x-cloak
        style="position:fixed;inset:0;z-index:80;"
        role="dialog"
        aria-modal="true"
        aria-label="Subscription Settings"
        data-testid="subscription-settings-drawer"
    >
        <div
            class="sub-drawer-backdrop"
            style="position:fixed;inset:0;z-index:80;background:rgba(15,23,42,0.45);transition:opacity 0.2s ease;"
            @click="closeSettings()"
            data-testid="subscription-settings-backdrop"
        ></div>
        <div
            class="sub-drawer-panel"
            style="position:fixed;top:0;right:0;bottom:0;z-index:81;height:100dvh;width:min(760px,100vw);background:#fff;box-shadow:-12px 0 40px rgba(15,23,42,0.2);display:flex;flex-direction:column;transition:transform 0.24s ease;"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
        >
            <div style="flex:0 0 auto;display:flex;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #e5e7eb;background:#fff;padding:16px 20px;">
                <div>
                    <h2 class="text-lg font-semibold text-primary">Subscription Settings</h2>
                    <p class="text-body-sm text-outline">Rules, pricing tiers, delivery slots, and holidays.</p>
                </div>
                <button
                    type="button"
                    x-ref="closeSettingsBtn"
                    @click="closeSettings()"
                    aria-label="Close settings panel"
                    data-testid="subscription-settings-close"
                    class="rounded-lg p-2 text-outline hover:bg-surface-subtle hover:text-primary"
                >
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div style="flex:1 1 auto;min-height:0;overflow-x:hidden;overflow-y:auto;padding:20px 20px 36px;background:#f8fafc;">
                <livewire:admin.subscriptions.settings :embedded="true" />
            </div>
        </div>
    </div>
</div>
