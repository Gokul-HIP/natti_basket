<div class="space-y-6">
    <x-admin.page-header
        title="Weekly Vegetable Baskets"
        subtitle="Schedule multi-product baskets with package quantities and configurable selling prices."
    >
        <x-slot:actions>
            @can('weekly-baskets.manage')
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New basket
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($baskets->isEmpty())
            <x-admin.empty-state
                icon="shopping_basket"
                title="No weekly baskets yet"
                description="Create a basket, add catalogue products with packages and quantities, then set the storefront schedule."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Order</th>
                            <th class="px-4 py-3 font-medium">Basket</th>
                            <th class="px-4 py-3 font-medium">Window</th>
                            <th class="px-4 py-3 font-medium">Items</th>
                            <th class="px-4 py-3 font-medium">Price</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($baskets as $basket)
                            @php
                                $isLive = $basket->isWindowOpen($now);
                                $isScheduled = $basket->is_active && $basket->starts_at > $now;
                                $isEnded = $basket->ends_at < $now;
                                if (! $basket->is_active) {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                } elseif ($isLive) {
                                    $statusLabel = 'Active';
                                    $statusVariant = 'success';
                                } elseif ($isScheduled) {
                                    $statusLabel = 'Scheduled';
                                    $statusVariant = 'new';
                                } elseif ($isEnded) {
                                    $statusLabel = 'Ended';
                                    $statusVariant = 'neutral';
                                } else {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                }
                            @endphp
                            <tr wire:key="weekly-basket-{{ $basket->id }}">
                                <td class="px-4 py-3 font-data-mono">{{ $basket->display_order }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $basket->name }}</div>
                                    @if ($basket->description)
                                        <div class="text-xs text-[var(--nb-text-secondary)] line-clamp-2">{{ $basket->description }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)] whitespace-nowrap">
                                    {{ $basket->starts_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                    →
                                    {{ $basket->ends_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                </td>
                                <td class="px-4 py-3 font-data-mono">{{ $basket->items_count }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-data-mono">₹{{ number_format(((int) $basket->selling_price_paise) / 100, 0) }}</div>
                                    @if ((int) $basket->mrp_paise > (int) $basket->selling_price_paise)
                                        <div class="text-xs text-[var(--nb-text-secondary)] line-through">₹{{ number_format(((int) $basket->mrp_paise) / 100, 0) }}</div>
                                    @endif
                                    @if ($basket->prices_manual)
                                        <div class="text-[11px] text-[var(--nb-text-muted)]">Manual price</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$statusVariant" :dot="true">{{ $statusLabel }}</x-admin.badge>
                                    @if ($basket->cart_lines_count > 0)
                                        <div class="mt-1 text-[11px] text-[var(--nb-text-muted)]">{{ $basket->cart_lines_count }} in carts</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @can('weekly-baskets.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $basket->id }})">
                                                Edit
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $basket->id }})">
                                                {{ $basket->is_active ? 'Disable' : 'Enable' }}
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="danger" size="sm" wire:click="deleteBasket({{ $basket->id }})" wire:confirm="Delete this weekly basket?">
                                                Delete
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $baskets->links() }}
            </div>
        @endif
    </x-admin.card>

    {{--
        Add and Edit share this one modal and one form; only the title and the submit label differ.
        Layout rules are plain CSS (nbw- prefix) so they do not depend on a Tailwind rebuild.
    --}}
    <x-admin.modal
        name="weekly-basket-form-modal"
        :title="$editingBasketId ? 'Edit weekly basket' : 'New weekly basket'"
        maxWidth="5xl"
    >
        @can('weekly-baskets.manage')
            <style>
                /* Panel, body and root of the shared modal, scoped to this form via :has(). */
                [role="dialog"]:has(.nbw-shell) > [x-ref="panel"] {
                    max-width: 1040px;
                }

                [role="dialog"]:has(.nbw-shell) > [x-ref="panel"] > .overflow-y-auto {
                    scrollbar-width: none;
                    -ms-overflow-style: none;
                }

                [role="dialog"]:has(.nbw-shell) > [x-ref="panel"] > .overflow-y-auto::-webkit-scrollbar {
                    display: none;
                    width: 0;
                    height: 0;
                }

                .nbw-grid {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) minmax(0, 1.08fr);
                    gap: 28px;
                    align-items: start;
                }

                .nbw-col {
                    display: flex;
                    flex-direction: column;
                    gap: 16px;
                    min-width: 0;
                }

                .nbw-section-title {
                    margin: 0;
                    font-size: 0.6875rem;
                    font-weight: 700;
                    letter-spacing: 0.08em;
                    text-transform: uppercase;
                    color: var(--nb-text-secondary);
                }

                .nbw-pair {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                    gap: 14px;
                    align-items: end;
                }

                .nbw-label {
                    display: block;
                    margin-bottom: 6px;
                    font-size: 0.875rem;
                    font-weight: 600;
                    color: var(--nb-text-primary);
                }

                .nbw-error {
                    margin: 4px 0 0;
                    font-size: 0.75rem;
                    color: var(--nb-danger);
                }

                /* 42px / 10px radius: the admin field skin used by the custom selects. */
                .nbw-shell input:not([type="checkbox"]):not([type="radio"]),
                .nbw-shell .nb-cselect__trigger {
                    height: 42px;
                    min-height: 42px;
                    border-radius: 10px;
                    box-sizing: border-box;
                }

                .nbw-textarea {
                    display: block;
                    width: 100%;
                    height: auto;
                    resize: none;
                    border-radius: 10px;
                    box-sizing: border-box;
                    line-height: 1.25rem;
                }

                .nbw-counter {
                    margin-top: 4px;
                    text-align: right;
                    font-size: 0.6875rem;
                    color: var(--nb-text-muted);
                }

                .nbw-switch {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                    height: 42px;
                    padding: 0 12px;
                    border: 1px solid var(--nb-border-strong, var(--nb-border));
                    border-radius: 10px;
                    background: var(--nb-surface);
                    box-sizing: border-box;
                }

                .nbw-switch__text {
                    font-size: 0.875rem;
                    font-weight: 600;
                    color: var(--nb-text-primary);
                }

                .nbw-card {
                    display: flex;
                    flex-direction: column;
                    gap: 12px;
                    padding: 16px;
                    border: 1px solid var(--nb-border);
                    border-radius: 12px;
                    background: var(--nb-surface);
                }

                .nbw-card--muted {
                    background: var(--nb-surface-muted);
                }

                .nbw-card__head {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                }

                .nbw-card__title {
                    margin: 0;
                    font-size: 0.875rem;
                    font-weight: 600;
                    color: var(--nb-text-primary);
                }

                .nbw-card__meta {
                    font-size: 0.75rem;
                    color: var(--nb-text-secondary);
                }

                /* Product on its own row, then Package | Qty | Add, all 42px tall and aligned. */
                .nbw-add {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) 88px auto;
                    grid-template-areas:
                        "product product product"
                        "package qty add";
                    gap: 12px;
                    align-items: end;
                }

                .nbw-add__product { grid-area: product; min-width: 0; }
                .nbw-add__package { grid-area: package; min-width: 0; }
                .nbw-add__qty { grid-area: qty; min-width: 0; }
                .nbw-add__button { grid-area: add; }

                .nbw-add__button .nbw-btn,
                .nbw-btn {
                    height: 42px;
                    min-height: 42px;
                    padding-inline: 16px;
                    border-radius: 10px;
                    white-space: nowrap;
                }

                .nbw-list {
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                    max-height: 224px;
                    overflow-y: auto;
                    scrollbar-width: none;
                    -ms-overflow-style: none;
                }

                .nbw-list::-webkit-scrollbar {
                    display: none;
                    width: 0;
                    height: 0;
                }

                .nbw-empty {
                    padding: 18px 12px;
                    border: 1px dashed var(--nb-border-strong, var(--nb-border));
                    border-radius: 10px;
                    text-align: center;
                    font-size: 0.8125rem;
                    color: var(--nb-text-secondary);
                }

                .nbw-row {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) auto 72px auto;
                    gap: 10px;
                    align-items: center;
                    padding: 8px 10px;
                    border: 1px solid var(--nb-border);
                    border-radius: 10px;
                    background: var(--nb-surface);
                }

                .nbw-row__name {
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                    font-size: 0.875rem;
                    font-weight: 600;
                    color: var(--nb-text-primary);
                }

                .nbw-row__package {
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                    font-size: 0.75rem;
                    color: var(--nb-text-secondary);
                }

                .nbw-row__price {
                    text-align: right;
                    white-space: nowrap;
                    font-size: 0.8125rem;
                    font-weight: 600;
                    color: var(--nb-text-primary);
                }

                .nbw-row__price s {
                    display: block;
                    font-size: 0.6875rem;
                    font-weight: 400;
                    color: var(--nb-text-secondary);
                }

                .nbw-shell .nbw-row__qty {
                    height: 34px;
                    min-height: 34px;
                    width: 100%;
                    padding: 0 8px;
                    border-radius: 8px;
                }

                .nbw-remove {
                    flex: none;
                    white-space: nowrap;
                }

                .nbw-pricing-note {
                    display: flex;
                    flex-wrap: wrap;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    font-size: 0.75rem;
                    color: var(--nb-text-secondary);
                }

                .nbw-save {
                    font-weight: 700;
                    color: var(--nb-brand-secondary);
                }

                .nbw-actions {
                    display: flex;
                    justify-content: flex-end;
                    gap: 10px;
                    width: 100%;
                }

                @media (max-width: 1023px) {
                    .nbw-grid {
                        grid-template-columns: minmax(0, 1fr);
                        gap: 22px;
                    }
                }

                /* Mobile: bottom sheet, single column, fixed footer with 48px buttons. */
                @media (max-width: 768px) {
                    [role="dialog"]:has(.nbw-shell) {
                        align-items: flex-end;
                        padding: 0;
                    }

                    [role="dialog"]:has(.nbw-shell) > [x-ref="panel"] {
                        width: 100%;
                        max-width: none;
                        max-height: 92vh;
                        max-height: 92dvh;
                        border-radius: 20px 20px 0 0;
                    }

                    .nbw-pair {
                        grid-template-columns: minmax(0, 1fr);
                    }

                    .nbw-actions {
                        padding-bottom: env(safe-area-inset-bottom, 0);
                    }

                    .nbw-actions .nbw-btn {
                        flex: 1 1 0;
                        height: 48px;
                        min-height: 48px;
                    }

                    .nbw-row {
                        grid-template-columns: minmax(0, 1fr) 72px auto;
                    }

                    .nbw-row__price {
                        grid-column: 1;
                        grid-row: 2;
                        text-align: left;
                    }

                    .nbw-row__price s {
                        display: inline;
                        margin-left: 6px;
                    }
                }
            </style>

            <form id="weekly-basket-form" wire:submit="saveBasket" class="nbw-shell">
                <div class="nbw-grid">
                    <section class="nbw-col" aria-labelledby="nbw-details-title">
                        <h4 id="nbw-details-title" class="nbw-section-title">Basket details</h4>

                        <x-admin.input label="Basket name" wire:model="name" />

                        <div x-data>
                            <label for="nbw-description" class="nbw-label">Short description</label>
                            <textarea
                                id="nbw-description"
                                wire:model="description"
                                rows="3"
                                class="nbw-textarea w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text transition-colors focus:outline-none focus:ring-3 focus:border-input-focus focus:ring-input-focus/15"
                            ></textarea>
                            <div class="nbw-counter"><span x-text="($wire.description ?? '').length">{{ mb_strlen($description) }}</span> / 2000</div>
                            @error('description') <p class="nbw-error">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <div class="nbw-pair nbw-pair--keep">
                                <x-admin.input label="Starts" type="datetime-local" wire:model="startsAt" />
                                <x-admin.input label="Ends" type="datetime-local" wire:model="endsAt" />
                            </div>
                            @error('ends_at') <p class="nbw-error">{{ $message }}</p> @enderror
                        </div>

                        <div class="nbw-pair nbw-pair--keep">
                            <x-admin.input label="Display order" type="number" min="0" wire:model="displayOrder" />
                            <div class="nbw-switch" title="Inactive baskets stay hidden on the storefront.">
                                <span class="nbw-switch__text">Active</span>
                                <x-admin.toggle wire:model.live="isActive" aria-label="Active" />
                            </div>
                        </div>
                    </section>

                    <section class="nbw-col" aria-labelledby="nbw-products-title">
                        <h4 id="nbw-products-title" class="nbw-section-title">Products and pricing</h4>

                        <div class="nbw-card">
                            <div class="nbw-card__head">
                                <h5 class="nbw-card__title">Basket products</h5>
                                <span class="nbw-card__meta">{{ count($selectedItems) }} item(s)</span>
                            </div>

                            <div class="nbw-add">
                                <div class="nbw-add__product">
                                    <x-admin.select
                                        label="Product"
                                        wire:model.live="addProductId"
                                        :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->name])->all()"
                                    />
                                </div>
                                <div class="nbw-add__package">
                                    <x-admin.select
                                        label="Package"
                                        wire:model="addPackageId"
                                        :options="$packages->mapWithKeys(fn ($p) => [$p->id => $p->label().' — ₹'.number_format(((int) $p->selling_price_paise) / 100, 2)])->all()"
                                    />
                                </div>
                                <div class="nbw-add__qty">
                                    <x-admin.input label="Qty" type="number" min="1" wire:model="addQuantity" />
                                </div>
                                <div class="nbw-add__button">
                                    <x-admin.button type="button" variant="secondary" size="sm" class="nbw-btn" wire:click="addSelectedItem">
                                        Add
                                    </x-admin.button>
                                </div>
                            </div>
                            @error('items') <p class="nbw-error">{{ $message }}</p> @enderror
                            @error('selectedItems') <p class="nbw-error">{{ $message }}</p> @enderror
                            @error('addPackageId') <p class="nbw-error">{{ $message }}</p> @enderror

                            <div class="nbw-list">
                                @forelse ($selectedItems as $index => $row)
                                    <div class="nbw-row" wire:key="basket-item-{{ $row['product_id'] }}-{{ $row['product_package_id'] }}">
                                        <div class="min-w-0">
                                            <div class="nbw-row__name" title="{{ $row['product_name'] }}">{{ $row['product_name'] }}</div>
                                            <div class="nbw-row__package">{{ $row['package_label'] }}</div>
                                        </div>
                                        <div class="nbw-row__price">
                                            ₹{{ number_format(((int) $row['selling_paise']) / 100, 0) }}
                                            @if ((int) $row['mrp_paise'] > (int) $row['selling_paise'])
                                                <s>₹{{ number_format(((int) $row['mrp_paise']) / 100, 0) }}</s>
                                            @endif
                                        </div>
                                        <input
                                            type="number"
                                            min="1"
                                            wire:model.live="selectedItems.{{ $index }}.quantity"
                                            aria-label="Quantity for {{ $row['product_name'] }}"
                                            class="nbw-row__qty border border-input-border bg-input-bg text-body-md text-input-text"
                                        >
                                        <x-admin.button type="button" variant="danger" size="sm" class="nbw-remove" wire:click="removeSelectedItem({{ $index }})">
                                            Remove
                                        </x-admin.button>
                                    </div>
                                @empty
                                    <div class="nbw-empty">No products added yet.</div>
                                @endforelse
                            </div>
                        </div>

                        <div class="nbw-card nbw-card--muted">
                            <div class="nbw-card__head">
                                <div>
                                    <h5 class="nbw-card__title">Pricing</h5>
                                    <p class="nbw-card__meta">
                                        Calculated: MRP ₹{{ number_format($calculatedMrpPaise / 100, 2) }}
                                        · Sell ₹{{ number_format($calculatedSellingPaise / 100, 2) }}
                                    </p>
                                </div>
                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="resetPricesToCalculated">
                                    Reset to calculated
                                </x-admin.button>
                            </div>
                            <div class="nbw-pair nbw-pair--keep">
                                <x-admin.input label="Final MRP (₹)" type="number" step="0.01" min="0" wire:model.live="mrpRupees" />
                                <x-admin.input label="Final price (₹)" type="number" step="0.01" min="0" wire:model.live="sellingRupees" />
                            </div>
                            @php
                                $finalMrp = (int) round(((float) $mrpRupees) * 100);
                                $finalSell = (int) round(((float) $sellingRupees) * 100);
                                $savings = max(0, $finalMrp - $finalSell);
                            @endphp
                            <div class="nbw-pricing-note">
                                <span>{{ $pricesManual ? 'Manual override active.' : 'Final prices track calculated component totals.' }}</span>
                                @if ($savings > 0)
                                    <span class="nbw-save">Customers save ₹{{ number_format($savings / 100, 2) }}</span>
                                @endif
                            </div>
                        </div>
                    </section>
                </div>
            </form>
        @endcan

        <x-slot:footer>
            @can('weekly-baskets.manage')
                <div class="nbw-actions">
                    <x-admin.button type="button" variant="secondary" size="sm" class="nbw-btn" x-on:click="$dispatch('close-modal', 'weekly-basket-form-modal')">
                        Cancel
                    </x-admin.button>
                    <x-admin.button type="submit" form="weekly-basket-form" variant="primary" size="sm" class="nbw-btn">
                        {{ $editingBasketId ? 'Save changes' : 'Save basket' }}
                    </x-admin.button>
                </div>
            @endcan
        </x-slot:footer>
    </x-admin.modal>
</div>
