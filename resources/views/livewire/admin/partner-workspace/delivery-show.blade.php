<div class="space-y-6">
    <x-admin.page-header
        title="Delivery {{ $order?->order_code ?? $deliveryReference }}"
        subtitle="{{ $order?->assignedStore?->name ?? 'Partner Workspace' }}"
    >
        <x-slot:actions>
            <x-admin.button href="{{ route('admin.partner.deliveries') }}" variant="secondary" size="sm">Back to Deliveries</x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if ($order === null)
        <x-admin.empty-state icon="local_shipping" title="Delivery not found" description="No assigned order matches this reference." />
    @else
        @php
            $addr = $order->delivery_address_snapshot ?? [];
            $phone = trim((string) ($addr['phone'] ?? ''));
            $telHref = $phone !== '' ? 'tel:'.preg_replace('/[^\d+]/', '', $phone) : '';
            $maps = \App\Support\MapsLink::resolveForOrder($order);
            $slotEnum = $order->delivery_slot instanceof \App\Enums\DeliverySlot
                ? $order->delivery_slot
                : (is_string($order->delivery_slot) ? \App\Enums\DeliverySlot::tryFrom($order->delivery_slot) : null);
            $slotDisplay = $slotEnum !== null
                ? trim($slotEnum->label().($slotEnum->window() !== '' ? ' '.$slotEnum->window() : ''))
                : '';
            $dateDisplay = $order->scheduled_delivery_date?->format('D, j M') ?? '';
            $whenDisplay = trim(implode(' · ', array_filter([$dateDisplay, $slotDisplay])));
            $isSubscription = str_starts_with(strtoupper((string) $order->order_code), 'NB-SUB-')
                || str_starts_with((string) ($order->place_idempotency_key ?? ''), 'sub-del-');
            $itemCount = count($formattedItems);
            $paymentBadge = null;
            if ($order->payment_status?->value === 'paid') {
                if ($isSubscription) {
                    $paymentBadge = 'Paid via subscription';
                } elseif ((int) ($order->wallet_applied_paise ?? 0) > 0 && (int) ($order->payable_paise ?? 0) === 0) {
                    $paymentBadge = 'Wallet';
                } else {
                    $paymentBadge = 'Paid online';
                }
            }
        @endphp
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="min-w-0">
                <div class="lg:sticky lg:top-20">
                    <x-admin.card title="Delivery Destination">
                <div class="space-y-3 text-sm text-[var(--nb-text-primary)]">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-base text-primary">{{ $addr['recipient_name'] ?? 'Recipient' }}</span>
                        @if ($isSubscription)
                            <x-admin.badge variant="info">Subscription</x-admin.badge>
                        @endif
                        @if ($paymentBadge !== null)
                            <x-admin.badge variant="delivered">{{ $paymentBadge }}</x-admin.badge>
                        @endif
                        <x-admin.badge variant="neutral">{{ $itemCount }} {{ $itemCount === 1 ? 'item' : 'items' }}</x-admin.badge>
                    </div>

                    @if ($maps['display'] !== '')
                        <p class="text-[var(--nb-text-secondary)] leading-relaxed">{{ $maps['display'] }}</p>
                    @endif

                    @if ($whenDisplay !== '')
                        <div class="flex items-center gap-1.5 text-xs font-medium text-primary">
                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">schedule</span>
                            <span>{{ $whenDisplay }}</span>
                        </div>
                    @endif

                    @if ($order->delivery_instructions)
                        <div class="rounded-lg bg-surface-container-low border border-border-subtle px-3 py-2 text-xs text-[var(--nb-text-secondary)]">
                            <strong class="text-primary">Instructions:</strong> {{ $order->delivery_instructions }}
                        </div>
                    @endif

                    <div class="flex flex-col sm:flex-row sm:flex-wrap gap-2 pt-1">
                        @if ($telHref !== '')
                            <a
                                href="{{ $telHref }}"
                                class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto h-11 sm:h-9 px-4 rounded-control bg-primary text-on-primary text-sm font-semibold hover:opacity-95 transition-opacity"
                            >
                                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">call</span>
                                <span>Call {{ $phone }}</span>
                            </a>
                        @endif
                        @if ($maps['navigate'] !== '')
                            <a
                                href="{{ $maps['navigate'] }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto h-11 sm:h-9 px-4 rounded-control border border-input-border bg-card text-primary text-sm font-semibold hover:bg-surface-container-low transition-colors"
                            >
                                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">directions</span>
                                <span>Navigate</span>
                            </a>
                        @endif
                        @if ($maps['view'] !== '')
                            <a
                                href="{{ $maps['view'] }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center justify-center gap-1.5 w-full sm:w-auto h-11 sm:h-9 px-4 rounded-control border border-input-border bg-card text-primary text-sm font-semibold hover:bg-surface-container-low transition-colors"
                            >
                                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">map</span>
                                <span>View on map</span>
                            </a>
                        @endif
                    </div>
                    @if ($maps['has_exact_pin'])
                        <p class="inline-flex items-center gap-1 rounded-full bg-surface-container px-2.5 py-0.5 text-xs font-semibold text-primary">
                            <span class="material-symbols-outlined text-[14px]" aria-hidden="true">location_on</span>
                            <span>Exact pin from customer</span>
                        </p>
                    @elseif ($maps['approximate'] && $maps['view'] !== '')
                        <p class="text-xs text-outline">Approximate location — confirm with the customer</p>
                    @endif
                </div>
            </x-admin.card>
                </div>
            </div>

            <x-admin.card title="Items to Deliver">
                @if ($itemCount === 0)
                    <p class="py-4 text-sm text-[var(--nb-text-secondary)]">Items are being prepared</p>
                @else
                    <ul class="divide-y divide-[var(--nb-border)] text-sm">
                        @foreach ($formattedItems as $item)
                            <li class="flex items-center gap-3 py-2.5">
                                @if (! empty($item['image_url']))
                                    <img
                                        src="{{ $item['image_url'] }}"
                                        alt="{{ $item['name'] }}"
                                        class="h-12 w-12 shrink-0 rounded-lg object-cover border border-[var(--nb-border)]"
                                        onerror="this.style.display='none'; if (this.nextElementSibling) this.nextElementSibling.classList.remove('hidden');"
                                    />
                                    <span class="hidden h-12 w-12 shrink-0 rounded-lg bg-surface-container flex items-center justify-center text-secondary">
                                        <span class="material-symbols-outlined text-[20px]">{{ $item['is_basket'] ? 'shopping_basket' : 'eco' }}</span>
                                    </span>
                                @else
                                    <span class="h-12 w-12 shrink-0 rounded-lg bg-surface-container flex items-center justify-center text-secondary">
                                        <span class="material-symbols-outlined text-[20px]">{{ $item['is_basket'] ? 'shopping_basket' : 'eco' }}</span>
                                    </span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium text-[var(--nb-text-primary)] truncate">{{ $item['name'] }}</div>
                                    @if ($item['pack_label'] !== '')
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $item['pack_label'] }}</div>
                                    @endif
                                </div>
                                <span class="shrink-0 font-semibold text-[var(--nb-text-primary)]">{{ $item['qty_label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-admin.card>
        </div>

        <x-admin.card title="Delivery Actions">
            <div class="mb-4 flex items-center gap-3 text-sm">
                <span>Order Status: <x-admin.badge :variant="$order->order_status->badgeColor()">{{ $order->order_status->label() }}</x-admin.badge></span>
                <span>Delivery Status: <x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></span>
            </div>

            <div class="space-y-3">
                @if ($order->order_status->value === 'ready_for_dispatch' && $order->delivery_status->value === 'partner_assigned')
                    <x-admin.button wire:click="dispatchOrder" variant="primary" size="sm" :disabled="$itemCount === 0">Dispatch Order</x-admin.button>
                @elseif ($order->delivery_status->value === 'out_for_delivery')
                    <input type="text" wire:model="notes" placeholder="Delivery notes..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                    <div class="flex flex-wrap gap-2">
                        <x-admin.button wire:click="markDelivered" variant="primary" size="sm" :disabled="$itemCount === 0">Mark Delivered</x-admin.button>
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
