<div class="space-y-6 min-w-0 max-w-full">
    <x-admin.page-header
        title="Delivery Management"
        subtitle="{{ $isDeliveryPartner ? 'View and complete your assigned deliveries.' : 'Track dispatch readiness, store & partner assignments, failed deliveries, and returns.' }}"
    />

    <x-admin.card class="min-w-0 max-w-full">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="min-w-0">
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search Order Code</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="NB-ORD-..." class="w-full min-w-0 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
            </div>
            <div class="min-w-0">
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Status</label>
                <select wire:model.live="deliveryStatus" class="w-full min-w-0 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Delivery Statuses</option>
                    @foreach ($deliveryStatuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Date</label>
                <select wire:model.live="dateFilter" class="w-full min-w-0 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="all">All Dates</option>
                    <option value="today">Today</option>
                    <option value="tomorrow">Tomorrow</option>
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false" class="min-w-0 max-w-full overflow-hidden">
        @if ($orders->isEmpty())
            <x-admin.empty-state icon="local_shipping" title="No deliveries found" description="No orders match the selected delivery filter." />
        @else
            @php
                $formatSlot = static function ($order): string {
                    $slot = $order->delivery_slot instanceof \App\Enums\DeliverySlot
                        ? $order->delivery_slot
                        : (is_string($order->delivery_slot) ? \App\Enums\DeliverySlot::tryFrom($order->delivery_slot) : null);
                    $slotPart = $slot !== null ? trim($slot->label().($slot->window() !== '' ? ' '.$slot->window() : '')) : '';
                    $datePart = $order->scheduled_delivery_date?->format('D, j M') ?? '';

                    return trim(implode(' · ', array_filter([$datePart, $slotPart]))) ?: 'Unscheduled';
                };
                $isSub = static fn ($order): bool => str_starts_with(strtoupper((string) $order->order_code), 'NB-SUB-')
                    || str_starts_with((string) ($order->place_idempotency_key ?? ''), 'sub-del-');
            @endphp

            {{-- Mobile stacked cards (< 768px) --}}
            <div class="divide-y divide-[var(--nb-border)] md:hidden">
                @foreach ($orders as $order)
                    <div class="p-4 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0 flex flex-wrap items-center gap-1.5">
                                <span class="font-semibold text-sm text-[var(--nb-text-primary)]">{{ $order->order_code }}</span>
                                @if ($isSub($order))
                                    <x-admin.badge variant="info">Subscription</x-admin.badge>
                                @endif
                            </div>
                            <x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge>
                        </div>
                        <div class="text-xs text-[var(--nb-text-secondary)] space-y-0.5">
                            <div>{{ $order->serviceArea?->area?->name ?? '—' }}</div>
                            <div>{{ $formatSlot($order) }}</div>
                            <div>{{ (int) ($order->items_count ?? 0) }} {{ ((int) ($order->items_count ?? 0)) === 1 ? 'item' : 'items' }}</div>
                            @unless ($isDeliveryPartner)
                                <div>Store: {{ $order->assignedStore?->name ?? 'Unassigned' }} · Partner: {{ $order->assignedDeliveryPartner?->user?->name ?? 'Unassigned' }}</div>
                            @endunless
                        </div>
                        @if ($isDeliveryPartner)
                            <x-admin.button href="{{ route('admin.partner.deliveries.show', $order->id) }}" variant="secondary" size="sm" class="w-full justify-center">Open</x-admin.button>
                        @else
                            <x-admin.button href="{{ route('admin.orders.show', $order) }}" variant="secondary" size="sm" class="w-full justify-center">Open Order</x-admin.button>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- Desktop table (>= 768px) --}}
            <div class="hidden md:block overflow-x-auto max-w-full">
                <table class="w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3">Order</th>
                            <th class="whitespace-nowrap px-4 py-3">{{ $isDeliveryPartner ? 'Customer area' : 'Area' }}</th>
                            @if ($isDeliveryPartner)
                                <th class="whitespace-nowrap px-4 py-3">Delivery date &amp; slot</th>
                                <th class="whitespace-nowrap px-4 py-3">Items</th>
                            @else
                                <th class="whitespace-nowrap px-4 py-3">Assigned Store</th>
                                <th class="whitespace-nowrap px-4 py-3">Delivery Partner</th>
                            @endif
                            <th class="whitespace-nowrap px-4 py-3">{{ $isDeliveryPartner ? 'Status' : 'Delivery Status' }}</th>
                            <th class="whitespace-nowrap px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($orders as $order)
                            <tr>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)] whitespace-nowrap">
                                    {{ $order->order_code }}
                                    @if ($isSub($order))
                                        <span class="ml-1.5"><x-admin.badge variant="info">Subscription</x-admin.badge></span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->serviceArea?->area?->name ?? '—' }}</td>
                                @if ($isDeliveryPartner)
                                    <td class="px-4 py-3 text-[var(--nb-text-secondary)] whitespace-nowrap">{{ $formatSlot($order) }}</td>
                                    <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ (int) ($order->items_count ?? 0) }}</td>
                                @else
                                    <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->assignedStore?->name ?? 'Unassigned' }}</td>
                                    <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->assignedDeliveryPartner?->user?->name ?? 'Unassigned' }}</td>
                                @endif
                                <td class="px-4 py-3"><x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if ($isDeliveryPartner)
                                        <x-admin.button href="{{ route('admin.partner.deliveries.show', $order->id) }}" variant="secondary" size="sm">Open</x-admin.button>
                                    @else
                                        <x-admin.button href="{{ route('admin.orders.show', $order) }}" variant="secondary" size="sm">Open Order</x-admin.button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($orders->hasPages())
                <div class="border-t border-[var(--nb-border)] px-[18px] py-[14px]">{{ $orders->links() }}</div>
            @endif
        @endif
    </x-admin.card>
</div>
