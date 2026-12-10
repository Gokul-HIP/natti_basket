<div class="space-y-6">
    <x-admin.page-header
        title="Delivery {{ $order?->order_code ?? $deliveryReference }}"
        subtitle="{{ $order?->assignedStore?->name ?? 'Partner Workspace' }}"
    >
        <x-slot:actions>
            <x-admin.button href="{{ route('admin.partner.deliveries') }}" variant="secondary" size="sm">Back to Deliveries</x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    @if ($order === null)
        <x-admin.empty-state icon="local_shipping" title="Delivery not found" description="No assigned order matches this reference." />
    @else
        @php
            $addr = $order->delivery_address_snapshot ?? [];
        @endphp
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-admin.card title="Delivery Destination">
                <div class="space-y-1 text-sm text-[var(--nb-text-primary)]">
                    <div class="font-semibold">{{ $addr['recipient_name'] ?? 'Recipient' }} ({{ $addr['phone'] ?? 'N/A' }})</div>
                    <div class="text-[var(--nb-text-secondary)]">
                        {{ $addr['address_line_1'] ?? '' }}
                        @if (! empty($addr['address_line_2'])) , {{ $addr['address_line_2'] }} @endif
                    </div>
                    <div class="text-xs text-[var(--nb-text-secondary)]">
                        {{ $addr['area_name'] ?? '' }} {{ $addr['city_name'] ?? '' }} — {{ $addr['pincode'] ?? '' }}
                    </div>
                    @if ($order->delivery_instructions)
                        <div class="pt-2 text-xs text-[var(--nb-text-secondary)]">Instructions: {{ $order->delivery_instructions }}</div>
                    @endif
                </div>
            </x-admin.card>

            <x-admin.card title="Items to Deliver">
                <ul class="divide-y divide-[var(--nb-border)] text-sm">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between py-1.5">
                            <span>{{ $item->product_name_snapshot }} ({{ $item->unit_quantity_snapshot }} {{ $item->unit_of_measure_snapshot }})</span>
                            <span class="font-medium">x {{ $item->quantity }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-admin.card>
        </div>

        <x-admin.card title="Delivery Actions">
            <div class="mb-4 flex items-center gap-3 text-sm">
                <span>Order Status: <x-admin.badge :variant="$order->order_status->badgeColor()">{{ $order->order_status->label() }}</x-admin.badge></span>
                <span>Delivery Status: <x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></span>
            </div>

            <div class="space-y-3">
                @if ($order->order_status->value === 'ready_for_dispatch' && $order->delivery_status->value === 'partner_assigned')
                    <x-admin.button wire:click="dispatchOrder" variant="primary" size="sm">Dispatch Order</x-admin.button>
                @elseif ($order->delivery_status->value === 'out_for_delivery')
                    <input type="text" wire:model="notes" placeholder="Delivery notes..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                    <div class="flex flex-wrap gap-2">
                        <x-admin.button wire:click="markDelivered" variant="primary" size="sm">Mark Delivered</x-admin.button>
                        <select wire:model="failureReason" class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                            @foreach ($failureReasons as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-admin.button wire:click="markDeliveryFailed" variant="secondary" size="sm">Mark Delivery Failed</x-admin.button>
                    </div>
                @elseif ($order->delivery_status->value === 'delivery_failed')
                    <div class="flex flex-wrap gap-2">
                        <x-admin.button wire:click="reattemptDelivery" variant="primary" size="sm">Reattempt Delivery</x-admin.button>
                        <x-admin.button wire:click="initiateReturnToStore" variant="secondary" size="sm">Return to Store</x-admin.button>
                    </div>
                @else
                    <p class="text-xs text-[var(--nb-text-secondary)]">No delivery actions available in the current status.</p>
                @endif
            </div>
        </x-admin.card>
    @endif
</div>
