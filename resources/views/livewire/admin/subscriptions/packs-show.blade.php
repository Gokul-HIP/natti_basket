<div class="space-y-6" data-testid="admin-subscription-pack-show">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-headline-lg text-primary">{{ $pack->name }}</h1>
                <x-admin.badge variant="info">{{ $pack->status->label() }}</x-admin.badge>
                @if ($isLocked)
                    <x-admin.badge variant="neutral">Locked</x-admin.badge>
                @endif
            </div>
            <p class="mt-0.5 text-body-md text-on-surface-variant">
                Delivery date: {{ $pack->delivery_date->format('D d M Y') }} · {{ $pack->items->count() }} items
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($pack->status !== \App\Enums\SubscriptionPackStatus::Cancelled)
                @if (! empty($canEdit) && ! $editing)
                    <x-admin.button variant="outline" size="sm" icon="edit" wire:click="startEdit" data-testid="pack-edit-items-btn">Edit items</x-admin.button>
                @endif
                <x-admin.button variant="primary" size="sm" icon="bolt" wire:click="createOrders">Create orders</x-admin.button>
                @if ($waitingCount > 0 || $needsCount > 0)
                    <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="retryFailed">Retry waiting orders</x-admin.button>
                @endif
                <x-admin.button variant="outline" size="sm" icon="cancel" wire:click="openCancelModal" data-testid="pack-cancel-open">Cancel pack</x-admin.button>
            @endif
        </div>
    </div>
    @if ($pack->status !== \App\Enums\SubscriptionPackStatus::Cancelled)
        <p class="-mt-4 text-right text-xs text-outline" data-testid="pack-cancel-note">
            @if (($cancellableOrdersCount ?? 0) > 0)
                Cancelling this pack will also cancel its {{ $cancellableOrdersCount }} {{ $cancellableOrdersCount === 1 ? 'order' : 'orders' }} and release their stock.
            @else
                No orders were created yet.
            @endif
        </p>
    @endif

    @if ($cancelModalOpen)
        <div style="position:fixed;inset:0;z-index:90;display:grid;place-items:center;padding:16px;" role="dialog" aria-modal="true" aria-label="Cancel daily pack" data-testid="pack-cancel-modal">
            <div style="position:fixed;inset:0;background:rgba(15,23,42,0.45);" wire:click="closeCancelModal"></div>
            <div class="relative z-10 w-full max-w-md rounded-2xl bg-card p-6 shadow-xl space-y-4">
                <h2 class="text-lg font-semibold text-primary">Cancel daily pack?</h2>
                <p class="text-body-sm text-on-surface-variant">
                    @if (($blockingOrdersCount ?? 0) > 0)
                        <strong>{{ $blockingOrdersCount }} {{ $blockingOrdersCount === 1 ? 'order is' : 'orders are' }} out for delivery or delivered.</strong> Cancel is blocked until those orders are handled.
                    @elseif (($cancellableOrdersCount ?? 0) > 0)
                        Cancelling this pack will cancel <strong>{{ $cancellableOrdersCount }}</strong> {{ $cancellableOrdersCount === 1 ? 'order' : 'orders' }}, release reserved stock, and reset delivery dates back to scheduled.
                    @else
                        No orders have been created for this pack yet. The pack will be marked cancelled.
                    @endif
                </p>
                <label class="block text-body-sm space-y-1">
                    <span class="font-medium">Reason (optional)</span>
                    <input type="text" wire:model="cancelReason" placeholder="Optional note for order timeline" class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <x-admin.button type="button" variant="outline" size="sm" wire:click="closeCancelModal">Keep pack</x-admin.button>
                    <x-admin.button type="button" variant="danger" size="sm" wire:click="cancelPack" data-testid="pack-cancel-confirm">Confirm cancel</x-admin.button>
                </div>
            </div>
        </div>
    @endif

    @if (session('pack_status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800">
            {{ session('pack_status') }}
        </div>
    @endif
    @error('pack')
        @if (empty($hasFractionalPiece) || ! str_contains($message, 'Piece items need whole numbers'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-body-sm text-red-800">{{ $message }}</div>
        @endif
    @enderror

    @if (! empty($hasFractionalPiece) && ! $editing)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-body-sm font-medium text-amber-900" data-testid="pack-piece-warning">
            <span>Piece items need whole numbers. Fix pack item quantities before creating orders.</span>
            @if (! empty($canEdit))
                <button type="button" wire:click="startEdit" class="shrink-0 rounded-full bg-amber-900 px-3 py-1 text-xs font-semibold text-white hover:opacity-90">Edit items</button>
            @endif
        </div>
    @endif

    @if (count($shortages) > 0)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-body-sm text-amber-900" data-testid="pack-stock-warning">
            <div class="font-semibold">Stock shortage warning</div>
            <ul class="mt-1 space-y-0.5">
                @foreach ($shortages as $s)
                    <li>• {{ $s['name'] }}: need {{ $s['needed'] }} {{ $s['unit'] }}, available {{ $s['available'] }} {{ $s['unit'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Progress & Counts --}}
    <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div class="font-semibold text-primary">Orders created {{ $createdCount }} of {{ $dueCount }}</div>
            <div class="text-body-sm text-outline">Waiting for stock: {{ $waitingCount }} · Skipped: {{ $skippedCount }} · Needs attention: {{ $needsCount }}</div>
        </div>
        @php
            $pct = $dueCount > 0 ? min(100, (int) round(($createdCount / $dueCount) * 100)) : 0;
        @endphp
        <div class="h-2 w-full rounded-full bg-surface-subtle overflow-hidden">
            <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%"></div>
        </div>
        @if ($isLocked)
            <p class="text-body-sm text-outline">Items are locked because orders exist. Individual orders can still be cancelled from Orders.</p>
        @endif
    </div>

    {{-- Pack items --}}
    <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-primary">Pack Items (per person)</h2>
            @if (! empty($canEdit) && ! $editing)
                <button type="button" wire:click="startEdit" class="rounded-full border border-border-subtle px-3 py-1 text-xs font-semibold text-primary hover:bg-surface-subtle">Edit items</button>
            @endif
        </div>

        @if ($editing)
            <div class="space-y-4" data-testid="pack-edit-form">
                <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
                    <label class="block text-body-sm space-y-1">
                        <span class="font-semibold">Pack name</span>
                        <input type="text" wire:model="editName" class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
                        @error('editName') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    </label>
                    <label class="block text-body-sm space-y-1">
                        <span class="font-semibold">Pack note</span>
                        <input type="text" wire:model="editNote" class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" placeholder="Optional packing note" />
                        @error('editNote') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    </label>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label for="pack-edit-search" class="block text-body-sm font-semibold">Add product</label>
                        <span wire:loading wire:target="editSearch" class="text-xs text-outline">Searching…</span>
                    </div>
                    <input
                        id="pack-edit-search"
                        type="text"
                        wire:model.live.debounce.250ms="editSearch"
                        placeholder="Search active products..."
                        autocomplete="off"
                        class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm"
                    />
                    <div class="rounded-xl border border-border-subtle bg-card overflow-y-auto" style="max-height:240px;">
                        @if ($editSearchProducts->isNotEmpty())
                            <ul class="divide-y divide-border-subtle">
                                @foreach ($editSearchProducts as $prod)
                                    @php
                                        $availStock = max(0, round((float) ($prod->stock_on_hand_sum ?? 0) - (float) ($prod->stock_reserved_sum ?? 0), 2));
                                        $unitLabel = $prod->unit_of_measure?->value ?? 'unit';
                                    @endphp
                                    <li wire:key="edit-pick-{{ $prod->id }}" class="flex items-center gap-3 px-3 py-2 text-body-sm hover:bg-surface-subtle">
                                        <div class="flex-1 min-w-0">
                                            <div class="font-semibold text-primary truncate">{{ $prod->name }}</div>
                                            <div class="text-xs text-outline truncate">{{ $prod->category?->name ?? 'Produce' }} · {{ $unitLabel }} · Stock: {{ $availStock }} {{ $unitLabel }}</div>
                                        </div>
                                        <button type="button" wire:click.prevent="addEditProduct({{ $prod->id }})" class="shrink-0 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary hover:bg-primary hover:text-white">Add</button>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="px-3 py-4 text-center text-body-sm text-outline">No products found</p>
                        @endif
                    </div>
                </div>

                <div class="space-y-2">
                    @foreach ($editItems as $idx => $item)
                        @php $isPiece = \App\Services\SubscriptionPackOrderService::isPieceUnit($item['unit'] ?? null); @endphp
                        <div wire:key="edit-item-{{ $idx }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-border-subtle bg-surface-subtle p-2.5 text-body-sm">
                            <div class="flex-1 min-w-[140px]">
                                <div class="font-semibold truncate">{{ $item['name'] }}</div>
                                <div class="text-outline text-xs">{{ $item['unit'] }} per person</div>
                            </div>
                            @if (! empty($item['variants']))
                                <select wire:model.live="editItems.{{ $idx }}.product_package_id" aria-label="Variant for {{ $item['name'] }}" class="rounded-control border border-input-border bg-input-bg px-2.5 py-1.5 text-body-sm">
                                    @foreach ($item['variants'] as $variant)
                                        <option value="{{ $variant['id'] }}">{{ $variant['label'] }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <input
                                type="number"
                                step="{{ $isPiece ? '1' : '0.25' }}"
                                min="{{ $isPiece ? '1' : '0.25' }}"
                                wire:model.live="editItems.{{ $idx }}.quantity_per_person"
                                aria-label="Quantity per person for {{ $item['name'] }}"
                                class="w-24 rounded-control border border-input-border bg-input-bg px-2.5 py-1.5 text-body-sm"
                            />
                            <button type="button" wire:click="removeEditItem({{ $idx }})" class="text-danger font-semibold px-2" aria-label="Remove {{ $item['name'] }}">×</button>
                            @error("editItems.{$idx}.quantity_per_person")
                                <p class="w-full text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
                @error('editItems') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror

                <div class="flex flex-wrap justify-end gap-2 border-t border-border-subtle pt-3">
                    <x-admin.button type="button" variant="outline" size="sm" wire:click="cancelEdit">Cancel</x-admin.button>
                    <x-admin.button type="button" variant="primary" size="sm" wire:click="saveEdit" data-testid="pack-edit-save">Save</x-admin.button>
                </div>
            </div>
        @else
            <ul class="divide-y divide-border-subtle text-body-sm">
                @foreach ($pack->items as $item)
                    @php
                        $qty = (float) $item->quantity_per_person;
                        $isBadPiece = \App\Services\SubscriptionPackOrderService::isPieceUnit($item->unit_snapshot) && ($qty < 1 || abs($qty - round($qty)) > 0.0001);
                    @endphp
                    <li class="flex justify-between py-2 px-2 rounded-lg {{ $isBadPiece ? 'bg-amber-50 text-amber-900 font-medium' : '' }}" @if ($isBadPiece) data-testid="pack-item-bad-piece" @endif>
                        <span class="font-medium">
                            {{ $item->name_snapshot }}
                            @if ($isBadPiece)
                                <span class="ml-2 rounded-full bg-amber-200 px-2 py-0.5 text-[11px] font-semibold text-amber-900">Whole number required</span>
                            @endif
                        </span>
                        <span>{{ rtrim(rtrim((string) $item->quantity_per_person, '0'), '.') }} {{ $item->unit_snapshot }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- Results table --}}
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle px-5 py-3">
            <h2 class="text-base font-semibold text-primary">Subscribers</h2>
            <div class="flex flex-wrap gap-1.5 text-xs">
                @foreach (['all' => 'All', 'created' => 'Created', 'waiting_for_stock' => 'Waiting for stock', 'needs_attention' => 'Needs attention', 'skipped' => 'Skipped'] as $k => $lbl)
                    <button type="button" wire:click="$set('filter', '{{ $k }}')" class="rounded-full px-3 py-1 font-semibold {{ $filter === $k ? 'bg-primary text-white' : 'bg-surface-subtle text-on-surface-variant' }}">{{ $lbl }}</button>
                @endforeach
            </div>
        </div>
        @if ($results->isNotEmpty())
            <x-admin.table :headers="['Subscriber', 'Members', 'Slot', 'Store / Partner', 'Status', 'Order / Reason']">
                @foreach ($results as $r)
                    <tr wire:key="res-{{ $r->id }}">
                        <td class="px-3 py-2.5 font-medium">{{ $r->subscription?->customer_name ?? '#'.$r->subscription_id }}</td>
                        <td class="px-3 py-2.5 text-body-sm">{{ $r->subscription?->members }}</td>
                        <td class="px-3 py-2.5 text-body-sm">{{ $r->subscription?->slot?->name ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-body-sm">
                            <div>{{ $r->subscription?->localStore?->name ?? 'Unassigned' }}</div>
                            @if ($r->order)
                                <div class="text-xs text-outline">{{ $r->order->assignedDeliveryPartner?->user?->name ?? $r->order->assignedDeliveryPartner?->partner_code ?? 'Partner: not assigned' }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-2.5"><x-admin.badge variant="neutral">{{ $r->status->label() }}</x-admin.badge></td>
                        <td class="px-3 py-2.5 text-body-sm">
                            @if ($r->order)
                                <a href="{{ route('admin.orders.show', $r->order->id) }}" class="font-semibold text-primary underline">{{ $r->order->order_code }}</a>
                            @elseif ($r->status === \App\Enums\SubscriptionPackResultStatus::NeedsAttention)
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div class="font-semibold text-danger">Order could not be created</div>
                                        @if ($r->reason)
                                            <div class="text-xs text-outline">{{ $r->reason }}</div>
                                        @endif
                                    </div>
                                    @if ($pack->status !== \App\Enums\SubscriptionPackStatus::Cancelled)
                                        <button
                                            type="button"
                                            wire:click="retrySingle({{ $r->subscription_id }})"
                                            class="shrink-0 rounded-full border border-border-subtle bg-card px-2.5 py-1 text-xs font-semibold text-primary hover:bg-surface-subtle"
                                            data-testid="pack-retry-single-{{ $r->subscription_id }}"
                                        >Retry</button>
                                    @endif
                                </div>
                            @else
                                {{ $r->reason ?: '—' }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <p class="p-5 text-body-sm text-outline">No results yet. Click “Create orders” to run generation.</p>
        @endif
    </div>
</div>
