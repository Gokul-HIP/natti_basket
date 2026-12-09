<div class="space-y-6">
    <x-admin.page-header
        title="Delivery {{ $order?->order_code ?? $deliveryReference }}"
        subtitle="{{ $order?->assignedStore?->name ?? 'Partner Workspace' }}"
    />

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    @if ($order === null)
        <x-admin.empty-state icon="local_shipping" title="Delivery not found" description="No assigned order matches this reference." />
    @else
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
                @endif
            </div>
        </x-admin.card>
    @endif
</div>
