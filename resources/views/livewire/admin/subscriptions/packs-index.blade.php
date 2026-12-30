<div
    class="space-y-6"
    data-testid="admin-subscription-packs-index"
    x-data="{
        createOpen: false,
        openCreate() { this.createOpen = true; document.body.style.overflow = 'hidden'; },
        closeCreate() { this.createOpen = false; document.body.style.overflow = ''; }
    }"
    @keydown.escape.window="if (createOpen) closeCreate()"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">Daily Packs</h1>
            <p class="mt-0.5 font-body-md text-on-surface-variant">
                Create a daily vegetable pack and generate one zero-payment order per due subscriber.
            </p>
        </div>
        <x-admin.button variant="primary" size="sm" icon="add" @click="openCreate()" data-testid="packs-open-create">
            Create pack
        </x-admin.button>
    </div>

    {{-- Filters --}}
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-48">
                <x-admin.select wire:model.live="status" :options="$statusOptions" placeholder="All Statuses" />
            </div>
            <input type="date" wire:model.live="dateFrom" aria-label="From date" class="rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
            <span class="text-outline text-body-sm">to</span>
            <input type="date" wire:model.live="dateTo" aria-label="To date" class="rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
            <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="resetFilters" class="ml-auto">Clear</x-admin.button>
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($packs->count() > 0)
            <x-admin.table :headers="['Delivery Date', 'Pack', 'Status', 'Items', 'Orders Created', 'Needs Attention', 'Created By', 'Actions']">
                @foreach ($packs as $pack)
                    @php
                        $dueTotal = $pack->created_count + $pack->needs_attention_count;
                        $variant = match ($pack->status) {
                            \App\Enums\SubscriptionPackStatus::OrdersCreated => 'ready',
                            \App\Enums\SubscriptionPackStatus::Published => 'info',
                            \App\Enums\SubscriptionPackStatus::PartiallyCreated => 'warning',
                            \App\Enums\SubscriptionPackStatus::Cancelled => 'danger',
                            default => 'neutral',
                        };
                    @endphp
                    <tr wire:key="pack-{{ $pack->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="px-3 py-3 font-medium whitespace-nowrap">{{ $pack->delivery_date->format('D d M Y') }}</td>
                        <td class="px-3 py-3">
                            <a href="{{ route('admin.subscriptions.packs.show', $pack->id) }}" class="font-semibold text-primary hover:underline">{{ $pack->name }}</a>
                        </td>
                        <td class="px-3 py-3"><x-admin.badge :variant="$variant">{{ $pack->status->label() }}</x-admin.badge></td>
                        <td class="px-3 py-3 text-body-sm">{{ $pack->items_count }} {{ $pack->items_count === 1 ? 'item' : 'items' }}</td>
                        <td class="px-3 py-3 text-body-sm font-medium">
                            @if ($pack->status === \App\Enums\SubscriptionPackStatus::Cancelled)
                                @php $cancelledTotal = (int) ($pack->cancelled_results_count ?? 0) + (int) ($pack->created_count ?? 0); @endphp
                                {{ $cancelledTotal > 0 ? "0 of {$cancelledTotal} (cancelled)" : '—' }}
                            @else
                                {{ $dueTotal > 0 ? "{$pack->created_count} of {$dueTotal}" : '—' }}
                            @endif
                        </td>
                        <td class="px-3 py-3 text-body-sm">{{ $pack->needs_attention_count }}</td>
                        <td class="px-3 py-3 text-body-sm text-outline">{{ $pack->creator?->name ?? 'System' }}</td>
                        <td class="px-3 py-3">
                            <a href="{{ route('admin.subscriptions.packs.show', $pack->id) }}" class="text-body-sm font-semibold text-primary hover:underline">View</a>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
            <div class="border-t border-border-subtle px-4 py-3">
                {{ $packs->links() }}
            </div>
        @else
            <div class="p-8 text-center">
                <p class="font-medium text-primary">No daily packs yet.</p>
                <p class="mt-1 text-body-sm text-outline">Click “Create pack” to plan tomorrow’s deliveries.</p>
            </div>
        @endif
    </div>

    {{-- Create Pack Slide-Over Drawer --}}
    <div x-show="createOpen" x-cloak style="position:fixed;inset:0;z-index:80;" role="dialog" aria-modal="true" aria-label="Create Daily Pack">
        <div style="position:fixed;inset:0;z-index:80;background:rgba(15,23,42,0.45);" @click="closeCreate()"></div>
        <div style="position:fixed;top:0;right:0;bottom:0;z-index:81;height:100dvh;width:min(680px,100vw);background:#fff;box-shadow:-12px 0 40px rgba(15,23,42,0.2);display:flex;flex-direction:column;">
            <div style="flex:0 0 auto;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #e5e7eb;padding:16px 20px;">
                <h2 class="text-lg font-semibold text-primary">Create Daily Pack</h2>
                <button type="button" @click="closeCreate()" aria-label="Close" class="rounded-lg p-2 text-outline hover:bg-surface-subtle hover:text-primary">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div style="flex:1 1 auto;min-height:0;overflow-x:hidden;overflow-y:auto;padding:20px 20px 32px;display:grid;gap:16px;align-content:start;">
                <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));">
                    <label class="block text-body-sm space-y-1">
                        <span class="font-semibold">Delivery date</span>
                        <input type="date" wire:model.live="packDate" class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
                        @error('packDate') <p class="text-danger">{{ $message }}</p> @enderror
                    </label>
                    <label class="block text-body-sm space-y-1">
                        <span class="font-semibold">Pack name</span>
                        <input type="text" wire:model="packName" class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" />
                        @error('packName') <p class="text-danger">{{ $message }}</p> @enderror
                    </label>
                </div>

                @if ($preview !== null)
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-body-sm text-emerald-900">
                        <strong>Due: {{ $preview['due'] }} {{ $preview['due'] === 1 ? 'subscriber' : 'subscribers' }}</strong> (members total {{ $preview['total_members'] }}).
                        Skipped on vacation: {{ $preview['skipped_vacation'] }}.
                        Not started/ended: {{ $preview['skipped_other'] }}.
                        No store assigned: {{ $preview['no_store'] }}.
                    </div>
                @endif

                <div class="space-y-2" data-testid="pack-product-picker">
                    <div class="flex items-center justify-between gap-2">
                        <label for="pack-prod-search" class="block text-body-sm font-semibold">Add product (qty per person)</label>
                        <span wire:loading wire:target="productSearch" class="text-xs text-outline">Searching…</span>
                    </div>
                    <input
                        id="pack-prod-search"
                        type="text"
                        wire:model.live.debounce.250ms="productSearch"
                        placeholder="Search active products..."
                        autocomplete="off"
                        class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm"
                    />
                    <div class="rounded-xl border border-border-subtle bg-card overflow-y-auto" style="max-height:280px;" data-testid="pack-product-results">
                        @if ($searchProducts->isNotEmpty())
                            <ul class="divide-y divide-border-subtle">
                                @foreach ($searchProducts as $prod)
                                    @php
                                        $availStock = max(0, round((float) ($prod->stock_on_hand_sum ?? 0) - (float) ($prod->stock_reserved_sum ?? 0), 2));
                                        $unitLabel = $prod->unit_of_measure?->value ?? 'unit';
                                        $thumbUrl = $prod->primaryImage ? app(\App\Services\CatalogueMediaService::class)->urlFor($prod->primaryImage->path) : null;
                                    @endphp
                                    <li wire:key="pick-prod-{{ $prod->id }}" class="flex items-center gap-3 px-3 py-2.5 text-body-sm hover:bg-surface-subtle">
                                        @if ($thumbUrl)
                                            <img src="{{ $thumbUrl }}" alt="{{ $prod->name }}" style="width:36px;height:36px;object-fit:cover;border-radius:8px;flex:0 0 36px;" />
                                        @else
                                            <div style="width:36px;height:36px;border-radius:8px;flex:0 0 36px;display:grid;place-items:center;background:#f1f5f9;color:#64748b;" aria-hidden="true">
                                                <span class="material-symbols-outlined text-[18px]">spa</span>
                                            </div>
                                        @endif
                                        <div class="flex-1 min-w-0">
                                            <div class="font-semibold text-primary truncate">{{ $prod->name }}</div>
                                            <div class="text-xs text-outline truncate">
                                                {{ $prod->category?->name ?? 'Produce' }} · {{ $unitLabel }} · Stock: {{ $availStock }} {{ $unitLabel }}
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            wire:click.prevent="addProduct({{ $prod->id }})"
                                            class="shrink-0 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary hover:bg-primary hover:text-white"
                                        >Add</button>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="px-3 py-4 text-center text-body-sm text-outline">No products found</p>
                        @endif
                    </div>
                </div>

                @if (count($packItems) > 0)
                    <div class="space-y-2">
                        @foreach ($packItems as $idx => $item)
                            @php $isPiece = \App\Services\SubscriptionPackOrderService::isPieceUnit($item['unit'] ?? null); @endphp
                            <div wire:key="pack-item-{{ $idx }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-border-subtle bg-surface-subtle p-2.5 text-body-sm">
                                <div class="flex-1 min-w-[140px]">
                                    <div class="font-semibold truncate">{{ $item['name'] }}</div>
                                    <div class="text-outline text-xs">{{ $item['unit'] }} per person</div>
                                </div>
                                @if (! empty($item['variants']))
                                    <select
                                        wire:model.live="packItems.{{ $idx }}.product_package_id"
                                        aria-label="Variant for {{ $item['name'] }}"
                                        class="rounded-control border border-input-border bg-input-bg px-2.5 py-1.5 text-body-sm"
                                    >
                                        @foreach ($item['variants'] as $variant)
                                            <option value="{{ $variant['id'] }}">{{ $variant['label'] }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <input
                                    type="number"
                                    step="{{ $isPiece ? '1' : '0.25' }}"
                                    min="{{ $isPiece ? '1' : '0.25' }}"
                                    wire:model.live="packItems.{{ $idx }}.quantity_per_person"
                                    aria-label="Quantity per person for {{ $item['name'] }}"
                                    class="w-24 rounded-control border border-input-border bg-input-bg px-2.5 py-1.5 text-body-sm"
                                />
                                <button type="button" wire:click="removeItem({{ $idx }})" class="text-danger font-semibold px-2" aria-label="Remove {{ $item['name'] }}">×</button>
                                @error("packItems.{$idx}.quantity_per_person")
                                    <p class="w-full text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>

                    <div class="rounded-xl border border-border-subtle bg-card overflow-hidden">
                        <div class="border-b border-border-subtle px-3 py-2 text-xs font-semibold text-primary">What each subscriber receives</div>
                        <table class="w-full text-left text-xs">
                            <thead class="bg-surface-subtle text-outline">
                                <tr>
                                    <th class="px-3 py-1.5">Item</th>
                                    <th class="px-3 py-1.5">1 member</th>
                                    <th class="px-3 py-1.5">2 members</th>
                                    <th class="px-3 py-1.5">4 members</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border-subtle">
                                @foreach ($packItems as $it)
                                    @php
                                        $q = (float) ($it['quantity_per_person'] ?? 0);
                                        $u = (string) ($it['unit'] ?? '');
                                        $fmtUnit = function (float $val) use ($u): string {
                                            $num = rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
                                            if ($u === 'piece' && abs($val - 1.0) > 0.0001) {
                                                return $num.' pieces';
                                            }
                                            if ($u === 'bunch' && abs($val - 1.0) > 0.0001) {
                                                return $num.' bunches';
                                            }
                                            if ($u === 'pack' && abs($val - 1.0) > 0.0001) {
                                                return $num.' packs';
                                            }

                                            return trim($num.' '.$u);
                                        };
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-1.5 font-medium">{{ $it['name'] }}</td>
                                        <td class="px-3 py-1.5">{{ $fmtUnit($q * 1) }}</td>
                                        <td class="px-3 py-1.5">{{ $fmtUnit($q * 2) }}</td>
                                        <td class="px-3 py-1.5">{{ $fmtUnit($q * 4) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @error('packItems') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror

                <label class="block text-body-sm space-y-1">
                    <span class="font-semibold">Pack note (shown on generated orders)</span>
                    <textarea wire:model="packNote" rows="2" class="w-full rounded-control border border-input-border bg-input-bg px-3 py-2 text-body-sm" placeholder="Optional packing note"></textarea>
                </label>

                <div class="flex flex-wrap justify-end gap-2 border-t border-border-subtle pt-4">
                    <x-admin.button type="button" variant="outline" size="sm" wire:click="saveDraft">Save draft</x-admin.button>
                    <x-admin.button type="button" variant="primary" size="sm" wire:click="publishPack">Publish</x-admin.button>
                </div>
            </div>
        </div>
    </div>
</div>
