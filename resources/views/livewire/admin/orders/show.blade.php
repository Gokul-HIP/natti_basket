@php
    $deliverySlotLabel = filled($order->delivery_slot)
        ? (\App\Enums\DeliverySlot::tryFrom((string) $order->delivery_slot)?->label() ?? $order->delivery_slot)
        : 'Slot not set';
@endphp
<div class="space-y-6">
    <x-admin.page-header
        title="Order {{ $order->order_code }}"
        subtitle="{{ $order->customerProfile?->user?->name ?? 'Customer' }} • {{ $order->serviceArea?->area?->city?->name }} / {{ $order->serviceArea?->area?->name }} • Scheduled: {{ $order->scheduled_delivery_date?->format('d M Y') ?? 'Unscheduled' }} • {{ $deliverySlotLabel }}"
    >
        <x-slot:actions>
            <x-admin.button href="{{ route('admin.orders.index') }}" variant="secondary" size="sm">Back to Orders</x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if ($errors->any())
        <x-admin.alert variant="danger">
            <ul class="list-disc pl-4 text-xs">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </x-admin.alert>
    @endif

    {{-- 4 Independent Status Summary Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.card>
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Order Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->order_status->badgeColor()">{{ $order->order_status->label() }}</x-admin.badge></div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Payment Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->payment_status->badgeColor()">{{ $order->payment_status->label() }}</x-admin.badge></div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Reservation Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->reservation_status->badgeColor()">{{ $order->reservation_status->label() }}</x-admin.badge></div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Delivery Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></div>
        </x-admin.card>
    </div>

    @php
        $addr = $order->delivery_address_snapshot ?? [];
        $canMutateAssignments = $order->payment_status->value !== 'refunded'
            && ! in_array($order->order_status->value, ['cancelled', 'completed', 'return_pending', 'returned_to_store'], true);
    @endphp

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Left 2 columns --}}
        <div class="space-y-6 lg:col-span-2">
            {{-- Customer & Address Summary --}}
            <x-admin.card title="Customer & Delivery Address" subtitle="Snapshot captured at order creation">
                <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Customer</div>
                        <div class="mt-1 font-semibold text-[var(--nb-text-primary)]">{{ $order->customerProfile?->user?->name ?? 'Customer' }}</div>
                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $order->customerProfile?->user?->mobile_number ?? ($addr['phone'] ?? 'No mobile') }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Delivery date and slot</div>
                        <div class="mt-1 font-medium text-[var(--nb-text-primary)]" data-testid="admin-delivery-schedule">
                            {{ $order->scheduled_delivery_date?->format('d M Y') ?? 'Unscheduled' }}
                            • {{ $deliverySlotLabel }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Destination</div>
                        <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $addr['recipient_name'] ?? 'Recipient' }} ({{ $addr['phone'] ?? 'N/A' }})</div>
                        <div class="text-xs text-[var(--nb-text-secondary)]">
                            {{ $addr['address_line_1'] ?? '' }}@if(! empty($addr['address_line_2'])), {{ $addr['address_line_2'] }}@endif
                            — {{ $addr['area_name'] ?? '' }}, {{ $addr['city_name'] ?? '' }} ({{ $addr['pincode'] ?? '' }})
                        </div>
                        @php $orderPinInfo = \App\Support\MapsLink::resolveForOrder($order); @endphp
                        <div class="mt-1.5">
                            @if ($orderPinInfo['has_exact_pin'])
                                <x-admin.badge variant="delivered">Exact pin from customer</x-admin.badge>
                            @else
                                <x-admin.badge variant="neutral">Approximate location — confirm with the customer</x-admin.badge>
                            @endif
                        </div>
                    </div>
                </div>
                @if ($order->is_subscription && $order->subscriptionPack)
                    <div class="mt-4 border-t border-[var(--nb-border)] pt-3 text-sm" data-testid="admin-order-sub-pack">
                        <span class="font-semibold text-[var(--nb-text-primary)]">Subscription pack:</span>
                        <a href="{{ route('admin.subscriptions.packs.show', $order->subscriptionPack->id) }}" class="font-medium text-[var(--nb-brand-secondary)] hover:underline">
                            {{ $order->subscriptionPack->name }}
                        </a>
                    </div>
                @endif
                @if ($order->invoice)
                    <div class="mt-4 text-sm">
                        <a href="{{ route('admin.orders.invoice', $order) }}" class="font-semibold text-[var(--nb-text-primary)]">Download invoice {{ $order->invoice->invoice_number }}</a>
                    </div>
                @endif
                @if ($order->delivery_instructions || $order->admin_notes)
                    <div class="mt-4 grid grid-cols-1 gap-3 border-t border-[var(--nb-border)] pt-3 text-xs sm:grid-cols-2">
                        @if ($order->delivery_instructions)
                            <div><span class="font-semibold text-[var(--nb-text-primary)]">Delivery Instructions:</span> <span class="text-[var(--nb-text-secondary)]">{{ $order->delivery_instructions }}</span></div>
                        @endif
                        @if ($order->admin_notes)
                            <div><span class="font-semibold text-[var(--nb-text-primary)]">Admin Notes:</span> <span class="text-[var(--nb-text-secondary)]">{{ $order->admin_notes }}</span></div>
                        @endif
                    </div>
                @endif
            </x-admin.card>

            {{-- Items & Pricing Table --}}
            <x-admin.card title="Order Items & Totals">
                @if ($canEditSubscriptionItems)
                    <div class="mb-3 flex justify-end">
                        <x-admin.button wire:click="openAddProductModal" variant="primary" size="sm" icon="add" data-testid="btn-add-sub-product">Add product</x-admin.button>
                    </div>
                @endif
                @if ($order->items->isEmpty() && $order->is_subscription)
                    <p class="rounded-lg border border-dashed border-[var(--nb-border)] px-4 py-6 text-center text-sm text-[var(--nb-text-secondary)]" data-testid="sub-order-empty-items">
                        No products yet. Add products for this delivery.
                    </p>
                @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                        <thead class="text-left text-xs uppercase text-[var(--nb-text-secondary)]">
                            <tr>
                                <th class="py-2 pr-4">Product</th>
                                <th class="py-2 pr-4">Unit Price</th>
                                <th class="py-2 pr-4">Qty</th>
                                <th class="py-2 text-right">Line Subtotal</th>
                                @if ($canEditSubscriptionItems)
                                    <th class="py-2 pl-4 text-right">Actions</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--nb-border)]">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="py-2.5 pr-4">
                                        <div class="font-medium text-[var(--nb-text-primary)]">{{ $item->product_name_snapshot }}</div>
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $item->package_label_snapshot ?: ($item->unit_quantity_snapshot.' '.$item->unit_of_measure_snapshot) }}</div>
                                    </td>
                                    <td class="py-2.5 pr-4" data-testid="admin-order-item-unit-{{ $item->id }}">
                                        @if ($order->is_subscription)
                                            <span>₹{{ number_format($item->unit_price_paise / 100, 2) }}</span>
                                            <div class="text-xs text-[var(--nb-text-secondary)]">Reporting price</div>
                                        @elseif ($item->deal_unit_price_paise !== null)
                                            <s class="text-xs text-[var(--nb-text-secondary)]">₹{{ number_format($item->unit_price_paise / 100, 2) }}</s>
                                            <span class="font-medium">₹{{ number_format($item->deal_unit_price_paise / 100, 2) }}</span>
                                            <div class="text-xs text-[var(--nb-text-secondary)]">Deal price</div>
                                        @else
                                            ₹{{ number_format($item->unit_price_paise / 100, 2) }}
                                        @endif
                                    </td>
                                    <td class="py-2.5 pr-4">
                                        @if ($canEditSubscriptionItems)
                                            <div class="flex items-center gap-1.5">
                                                <input
                                                    type="number"
                                                    step="0.25"
                                                    min="0.25"
                                                    wire:model="editItemQty.{{ $item->id }}"
                                                    placeholder="{{ $item->quantity }}"
                                                    class="w-20 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-2 py-1 text-xs"
                                                />
                                                <button type="button" wire:click="updateOrderItemQty({{ $item->id }})" class="text-xs font-semibold text-primary hover:underline">Save</button>
                                            </div>
                                        @else
                                            {{ $item->quantity }}
                                        @endif
                                    </td>
                                    <td class="py-2.5 text-right font-medium">
                                        @if ($order->is_subscription)
                                            ₹{{ number_format($item->line_subtotal_paise / 100, 2) }}
                                        @else
                                            ₹{{ number_format($item->line_subtotal_paise / 100, 2) }}
                                            @if ((int) $item->deal_discount_paise > 0)
                                                <div class="text-xs font-normal text-[var(--nb-text-secondary)]">Deal −₹{{ number_format($item->deal_discount_paise / 100, 2) }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    @if ($canEditSubscriptionItems)
                                        <td class="py-2.5 pl-4 text-right">
                                            <button type="button" wire:click="removeOrderItem({{ $item->id }})" class="text-xs font-semibold text-danger hover:underline">Remove</button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
                <div class="mt-4 space-y-1.5 border-t border-[var(--nb-border)] pt-3 text-sm">
                    @if ($order->is_subscription)
                        <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Reporting subtotal</span><span>₹{{ number_format($order->items->sum('line_subtotal_paise') / 100, 2) }}</span></div>
                        <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Payment</span><span>Covered by subscription</span></div>
                        <div class="flex justify-between border-t border-[var(--nb-border)] pt-2 text-base font-bold text-[var(--nb-text-primary)]">
                            <span>Payable Amount</span>
                            <span>₹0.00</span>
                        </div>
                    @else
                    <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Subtotal</span><span>₹{{ number_format($order->subtotal_paise / 100, 2) }}</span></div>
                    @if ((int) $order->discount_paise > 0)
                        <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Promo discount</span><span>-₹{{ number_format($order->discount_paise / 100, 2) }}</span></div>
                    @endif
                    @if ((int) $order->deal_discount_paise > 0)
                        <div class="flex justify-between text-[var(--nb-text-secondary)]" data-testid="admin-order-deal-discount"><span>Deal of the Day</span><span>-₹{{ number_format($order->deal_discount_paise / 100, 2) }}</span></div>
                    @endif
                    @if ((int) $order->coupon_discount_paise > 0)
                        @php
                            $promoSnap = is_array($order->promotion_snapshot) ? $order->promotion_snapshot : [];
                            $rateMode = $promoSnap['applied_rate_mode'] ?? null;
                            $rateBps = isset($promoSnap['applied_rate_bps']) ? (int) $promoSnap['applied_rate_bps'] : null;
                        @endphp
                        <div class="flex justify-between text-[var(--nb-text-secondary)]" data-testid="admin-order-coupon">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[16px] text-secondary" aria-hidden="true">confirmation_number</span>
                                Coupon
                                @if (filled($order->applied_coupon_code_snapshot))
                                    <span class="font-data-mono font-semibold text-[var(--nb-text-primary)]">{{ $order->applied_coupon_code_snapshot }}</span>
                                @endif
                                @if ($rateMode === 'alternate' && $rateBps)
                                    <span class="text-xs">(alternate {{ rtrim(rtrim(number_format($rateBps / 100, 2, '.', ''), '0'), '.') }}%)</span>
                                @elseif ($rateMode === 'normal' && $rateBps)
                                    <span class="text-xs">({{ rtrim(rtrim(number_format($rateBps / 100, 2, '.', ''), '0'), '.') }}% eligible)</span>
                                @endif
                            </span>
                            <span>-₹{{ number_format($order->coupon_discount_paise / 100, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Admin adjustment</span><span>-₹{{ number_format(($order->admin_adjustment_paise ?? 0) / 100, 2) }}</span></div>
                    <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Delivery Charge</span><span>₹{{ number_format($order->delivery_charge_paise / 100, 2) }}</span></div>
                    <div class="flex justify-between border-t border-[var(--nb-border)] pt-2 text-base font-bold text-[var(--nb-text-primary)]"><span>Payable Amount</span><span>₹{{ number_format($order->payable_amount_paise / 100, 2) }}</span></div>
                    @endif
                </div>
            </x-admin.card>

            <x-admin.card title="Admin adjustments" subtitle="Pre-capture ledger with item allocations and void history">
                @can('orders.admin-adjustments')
                    @if (in_array($order->payment_status->value, ['unpaid', 'failed'], true))
                        <div class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 md:grid-cols-3 md:items-end">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Amount (₹)</label>
                                <input type="text" wire:model="adjustmentAmountRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Reason</label>
                                <input type="text" wire:model="adjustmentReason" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                            </div>
                            <div>
                                <x-admin.button wire:click="applyAdminAdjustment" variant="secondary" size="sm">Apply adjustment</x-admin.button>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Void reason (used when voiding)</label>
                            <input type="text" wire:model="voidAdjustmentReason" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                        </div>
                    @endif
                @endcan

                <div class="space-y-3 text-sm">
                    @forelse ($order->adminAdjustments as $adjustment)
                        <div class="rounded-lg border border-[var(--nb-border)] p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="font-medium text-[var(--nb-text-primary)]">
                                        ₹{{ number_format($adjustment->amount_paise / 100, 2) }}
                                        — {{ $adjustment->reason }}
                                    </div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">
                                        By {{ $adjustment->createdBy?->name ?? '—' }}
                                        @if ($adjustment->voided_at)
                                            · Voided {{ $adjustment->voided_at }} by {{ $adjustment->voidedBy?->name ?? '—' }}
                                            @if ($adjustment->void_reason)
                                                ({{ $adjustment->void_reason }})
                                            @endif
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <x-admin.badge :variant="$adjustment->isActive() ? 'success' : 'neutral'">
                                        {{ $adjustment->status?->label() ?? $adjustment->status }}
                                    </x-admin.badge>
                                    @can('orders.admin-adjustments')
                                        @if ($adjustment->isActive() && in_array($order->payment_status->value, ['unpaid', 'failed'], true))
                                            <x-admin.button wire:click="voidAdminAdjustment({{ $adjustment->id }})" variant="secondary" size="sm">Void</x-admin.button>
                                        @endif
                                    @endcan
                                </div>
                            </div>
                            @if ($adjustment->allocations->isNotEmpty())
                                <ul class="mt-2 space-y-1 text-xs text-[var(--nb-text-secondary)]">
                                    @foreach ($adjustment->allocations as $allocation)
                                        <li>
                                            Item #{{ $allocation->order_item_id }}
                                            {{ $allocation->orderItem?->product_name_snapshot ? '('.$allocation->orderItem->product_name_snapshot.')' : '' }}
                                            → ₹{{ number_format($allocation->amount_paise / 100, 2) }}
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-[var(--nb-text-secondary)]">No admin adjustments on this order.</p>
                    @endforelse
                </div>
            </x-admin.card>

            {{-- Payments & Reconciliation --}}
            <x-admin.card title="Payments ({{ $paymentGatewayLabel }})" subtitle="At most one captured payment per order is permitted">
                @if ($showSandboxPaymentControls && $order->order_status->value === 'pending_payment' && in_array($order->payment_status->value, ['unpaid', 'failed', 'pending'], true))
                    @can('update', $order)
                        <div class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 md:grid-cols-3 md:items-end">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Method</label>
                                <select wire:model="paymentMethod" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                                    @foreach ($paymentMethods as $val => $label)
                                        <option value="{{ $val }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Sandbox Outcome</label>
                                <select wire:model="paymentSimulate" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                                    <option value="paid">Paid (Exact Amount)</option>
                                    <option value="failed">Failed</option>
                                    <option value="mismatch">Amount Mismatch</option>
                                    <option value="pending">Pending</option>
                                </select>
                            </div>
                            <div>
                                <x-admin.button wire:click="processSandboxPayment" wire:loading.attr="disabled" variant="primary" size="sm">Process Sandbox Payment</x-admin.button>
                            </div>
                        </div>
                    @endcan
                @endif

                @if ((int) $order->wallet_paise > 0 || $cashbackSummary['earned_paise'] > 0)
                    <div class="mb-3 grid grid-cols-1 gap-2 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-sm sm:grid-cols-3" data-testid="order-wallet-cashback">
                        @if ((int) $order->wallet_paise > 0)
                            <div>
                                <span class="block text-xs text-[var(--nb-text-secondary)]">Paid from wallet</span>
                                <b data-testid="order-wallet-used">₹{{ number_format($order->wallet_paise / 100, 2) }}</b>
                            </div>
                        @endif
                        @if ($cashbackSummary['earned_paise'] > 0)
                            <div>
                                <span class="block text-xs text-[var(--nb-text-secondary)]">Cashback earned</span>
                                <b data-testid="order-cashback-earned">₹{{ number_format($cashbackSummary['earned_paise'] / 100, 2) }}</b>
                                <span class="text-xs text-[var(--nb-text-secondary)]" data-testid="order-cashback-state">
                                    {{ $cashbackSummary['credited'] ? '(credited)' : ($cashbackSummary['cancelled'] ? '(cancelled — order was cancelled before delivery)' : '(credited after delivery)') }}
                                </span>
                            </div>
                            <div>
                                <span class="block text-xs text-[var(--nb-text-secondary)]">Cashback reversed</span>
                                <b data-testid="order-cashback-reversed">₹{{ number_format($cashbackSummary['reversed_paise'] / 100, 2) }}</b>
                                @foreach ($cashbackSummary['reversal_reasons'] as $reason)
                                    <span class="block text-xs text-[var(--nb-text-secondary)]" data-testid="order-cashback-reversal-reason">{{ $reason }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if ($referralNotice !== null)
                    <div class="mb-3 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-sm" data-testid="order-referral-notice">
                        <b>First order of a referred customer</b>
                        — referral reward {{ match ($referralNotice['status']) {
                            \App\Enums\ReferralStatus::Rewarded => 'paid',
                            \App\Enums\ReferralStatus::Reversed => 'reversed',
                            \App\Enums\ReferralStatus::Rejected => 'rejected',
                            default => 'pending',
                        } }}
                        <span class="block text-xs text-[var(--nb-text-secondary)]">
                            Referred by {{ $referralNotice['referrer_name'] }}:
                            ₹{{ number_format($referralNotice['referrer_reward_paise'] / 100, 2) }} to the referrer,
                            ₹{{ number_format($referralNotice['friend_reward_paise'] / 100, 2) }} to the customer.
                        </span>
                    </div>
                @endif

                <div class="space-y-2 text-sm">
                    @forelse ($order->payments as $payment)
                        <div class="rounded-lg border border-[var(--nb-border)] p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium text-[var(--nb-text-primary)]">{{ $payment->payment_reference }} ({{ $payment->payment_method->label() }} • {{ $payment->gatewayLabel() }})</span>
                                <x-admin.badge :variant="$payment->status->value === 'paid' ? 'success' : ($payment->status->value === 'failed' ? 'danger' : 'warning')">{{ $payment->status->label() }}</x-admin.badge>
                            </div>
                            <div class="mt-1 text-xs text-[var(--nb-text-secondary)]">
                                Expected: ₹{{ number_format($payment->expected_amount_paise / 100, 2) }} • Captured: ₹{{ number_format($payment->captured_amount_paise / 100, 2) }}
                                @if ($payment->paid_at) • Paid at {{ $payment->paid_at->setTimezone('Asia/Kolkata')->format('j M Y, g:i A') }} @endif
                            </div>
                            @if ($payment->status->value === 'reconciliation_required')
                                @can('payments.reconcile')
                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        <input type="text" wire:model="reconcileNotes" placeholder="Reconciliation notes..." class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-2 py-1 text-xs" />
                                        <x-admin.button wire:click="reconcilePayment({{ $payment->id }}, 'refund_captured')" variant="primary" size="sm">Refund Captured</x-admin.button>
                                        <x-admin.button wire:click="reconcilePayment({{ $payment->id }}, 'gateway_reversed')" variant="secondary" size="sm">Mark Gateway Reversed</x-admin.button>
                                    </div>
                                @endcan
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-[var(--nb-text-secondary)]">No payment attempts yet.</p>
                    @endforelse
                </div>
            </x-admin.card>

            {{-- Return-to-Store Management --}}
            @if ($order->orderReturn !== null)
                <x-admin.card title="Return Case {{ $order->orderReturn->return_code }}" subtitle="Status: {{ $order->orderReturn->status->label() }}">
                    <div class="space-y-4">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-[var(--nb-border)] text-xs">
                                <thead class="text-left uppercase text-[var(--nb-text-secondary)]">
                                    <tr>
                                        <th class="py-2 pr-3">Item</th>
                                        <th class="py-2 pr-3">Dispatched</th>
                                        <th class="py-2 pr-3">Received</th>
                                        <th class="py-2 pr-3">Sellable</th>
                                        <th class="py-2 pr-3">Damaged</th>
                                        <th class="py-2 pr-3">In Transit</th>
                                        @can('manageReturns', $order)
                                            <th class="py-2 pr-3">Receive Qty</th>
                                            <th class="py-2 pr-3">Inspect Sellable / Damaged</th>
                                        @endcan
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[var(--nb-border)]">
                                    @foreach ($order->orderReturn->items as $retItem)
                                        @php
                                            $inTransit = max(0, (float) $retItem->dispatched_quantity - (float) $retItem->cumulative_sellable_quantity - (float) $retItem->cumulative_damaged_quantity);
                                        @endphp
                                        <tr>
                                            <td class="py-2 pr-3 font-medium">{{ $retItem->orderItem?->product_name_snapshot }}</td>
                                            <td class="py-2 pr-3">{{ $retItem->dispatched_quantity }}</td>
                                            <td class="py-2 pr-3">{{ $retItem->cumulative_received_quantity }}</td>
                                            <td class="py-2 pr-3">{{ $retItem->cumulative_sellable_quantity }}</td>
                                            <td class="py-2 pr-3">{{ $retItem->cumulative_damaged_quantity }}</td>
                                            <td class="py-2 pr-3">{{ number_format($inTransit, 3) }}</td>
                                            @can('manageReturns', $order)
                                                <td class="py-2 pr-3">
                                                    <input type="text" wire:model="receiveQuantities.{{ $retItem->order_item_id }}" placeholder="0" class="w-16 rounded border border-[var(--nb-border)] px-2 py-1" />
                                                </td>
                                                <td class="py-2 pr-3">
                                                    <div class="flex gap-1">
                                                        <input type="text" wire:model="inspectSellableQuantities.{{ $retItem->order_item_id }}" placeholder="Sell" class="w-14 rounded border border-[var(--nb-border)] px-2 py-1" />
                                                        <input type="text" wire:model="inspectDamagedQuantities.{{ $retItem->order_item_id }}" placeholder="Dmg" class="w-14 rounded border border-[var(--nb-border)] px-2 py-1" />
                                                    </div>
                                                </td>
                                            @endcan
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @can('manageReturns', $order)
                            @if ($order->order_status->value === 'return_pending')
                                <div class="flex flex-wrap items-center gap-2">
                                    <input type="text" wire:model="returnNotes" placeholder="Receipt / inspection notes..." class="flex-1 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs" />
                                    <x-admin.button wire:click="receiveReturnBatch" variant="secondary" size="sm">Record Physical Receipt</x-admin.button>
                                    <x-admin.button wire:click="inspectReturnBatch" variant="primary" size="sm">Record Inspection & Restock</x-admin.button>
                                </div>
                            @endif
                        @endcan
                    </div>
                </x-admin.card>
            @endif

            {{-- Refunds --}}
            <x-admin.card title="Refunds" subtitle="Refund requests and Accounts Staff approval status">
                @if ($order->payment_status->value === 'paid' || $order->payment_status->value === 'partially_refunded')
                    @can('refunds.create')
                        <div class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 md:grid-cols-2 md:items-end" data-testid="order-refund-form">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Amount (₹) — refundable ₹{{ number_format($refundableRemainingPaise / 100, 2) }}</label>
                                <div class="flex gap-2">
                                    <input type="text" wire:model="refundAmountRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                                    <x-admin.button wire:click="fillFullRefund" variant="secondary" size="sm">Full</x-admin.button>
                                </div>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Refund To</label>
                                <select wire:model="refundDestination" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                                    @foreach ($refundDestinations as $destination)
                                        <option value="{{ $destination->value }}">{{ $destination->label() }}</option>
                                    @endforeach
                                </select>
                                @if ((int) $order->wallet_paise > 0)
                                    <p class="mt-1 text-xs text-[var(--nb-text-secondary)]">The part of this order paid from the store wallet always returns to the wallet.</p>
                                @endif
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Reason</label>
                                <input type="text" wire:model="refundReason" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                            </div>
                            <div>
                                <x-admin.button wire:click="requestRefund" wire:loading.attr="disabled" variant="secondary" size="sm">Request Refund</x-admin.button>
                            </div>
                        </div>
                    @endcan
                @endif

                <div class="space-y-2 text-sm">
                    @forelse ($order->refunds as $refund)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--nb-border)] p-3">
                            <div>
                                <div class="font-medium text-[var(--nb-text-primary)]">{{ $refund->refund_reference }} — ₹{{ number_format($refund->amount_paise / 100, 2) }}</div>
                                <div class="text-xs text-[var(--nb-text-secondary)]">{{ $refund->trigger_type }} • {{ $refund->destination->label() }} • {{ $refund->reason }}</div>
                                @if ($refund->failure_reason && in_array($refund->status->value, ['failed', 'reconciliation_required'], true))
                                    <div class="text-xs text-[var(--nb-danger-text)]">{{ $refund->failure_reason }}</div>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <x-admin.badge :variant="$refund->status->badgeColor()">{{ $refund->status->label() }}</x-admin.badge>
                                @can('refunds.approve')
                                    @if (in_array($refund->status->value, ['pending', 'approved'], true))
                                        <x-admin.button wire:click="approveRefund({{ $refund->id }})" wire:loading.attr="disabled" variant="primary" size="sm">Approve & Process</x-admin.button>
                                    @elseif ($refund->canBeRetried())
                                        <x-admin.button wire:click="approveRefund({{ $refund->id }})" wire:loading.attr="disabled" variant="primary" size="sm">Retry Refund</x-admin.button>
                                    @elseif ($refund->canBeReconciled())
                                        <x-admin.button wire:click="reconcileRefund({{ $refund->id }})" wire:loading.attr="disabled" variant="secondary" size="sm">Reconcile Gateway</x-admin.button>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-[var(--nb-text-secondary)]">No refunds requested.</p>
                    @endforelse
                </div>
            </x-admin.card>
        </div>

        {{-- Right column: Assignments, Fulfillment & Activity Timeline --}}
        <div class="space-y-6">
            <x-admin.card title="Store & Partner Assignment" subtitle="Independent store and partner controls">
                <div class="space-y-5 text-sm">
                    <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium text-[var(--nb-text-secondary)]">Assigned Store</span>
                            @if ($order->store_assignment_mode)
                                <x-admin.badge variant="info">{{ ucfirst($order->store_assignment_mode) }}</x-admin.badge>
                            @endif
                        </div>
                        <div class="mt-1 font-semibold text-[var(--nb-text-primary)]">
                            {{ $order->assignedStore?->name ?? 'Unassigned' }}
                        </div>

                        <label class="mt-3 mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Select Local Store</label>
                        <select wire:model="selectedStoreId" @if(! $canMutateAssignments) disabled @endif class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                            <option value="">Select store...</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                        @if ($canMutateAssignments)
                            @can('assignDelivery', $order)
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <x-admin.button wire:click="assignStore(false)" wire:loading.attr="disabled" variant="secondary" size="sm">Assign Store</x-admin.button>
                                    <x-admin.button wire:click="assignStore(true)" wire:loading.attr="disabled" variant="primary" size="sm">Auto-Assign Store</x-admin.button>
                                </div>
                            @endcan
                        @endif
                    </div>

                    <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium text-[var(--nb-text-secondary)]">Assigned Delivery Partner</span>
                            @if ($order->partner_assignment_mode)
                                <x-admin.badge variant="info">{{ ucfirst($order->partner_assignment_mode) }}</x-admin.badge>
                            @endif
                        </div>
                        <div class="mt-1 font-semibold text-[var(--nb-text-primary)]">
                            @if ($order->assignedDeliveryPartner !== null)
                                {{ $order->assignedDeliveryPartner->user?->name }} ({{ $order->assignedDeliveryPartner->partner_code }})
                            @else
                                Unassigned
                            @endif
                        </div>

                        <label class="mt-3 mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Select Delivery Partner</label>
                        <select wire:model="selectedPartnerId" @if(! $canMutateAssignments) disabled @endif class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                            <option value="">Select partner...</option>
                            @foreach ($partners as $partner)
                                <option value="{{ $partner->id }}">{{ $partner->user?->name }} ({{ $partner->partner_code }})</option>
                            @endforeach
                        </select>
                        @if ($canMutateAssignments)
                            @can('assignDelivery', $order)
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <x-admin.button wire:click="assignPartner(false)" wire:loading.attr="disabled" variant="secondary" size="sm">Assign Partner</x-admin.button>
                                    <x-admin.button wire:click="assignPartner(true)" wire:loading.attr="disabled" variant="primary" size="sm">Auto-Assign Partner</x-admin.button>
                                </div>
                            @endcan
                        @endif
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Fulfillment & Cancellation" subtitle="Available operational transitions">
                <div class="space-y-3">
                    @php
                        $hasOperationalAction = $availableNextStatuses !== [];
                        $emptySubOrder = $order->is_subscription && $order->items->isEmpty();
                    @endphp

                    @if ($availableNextStatuses !== [])
                        <div class="space-y-2" data-testid="fulfillment-status-options">
                            @foreach ($availableNextStatuses as $statusKey => $statusLabel)
                                @php
                                    $isBlockedEmpty = $emptySubOrder && in_array($statusKey, ['packing', 'ready_for_dispatch', 'out_for_delivery', 'delivered'], true);
                                @endphp
                                <label wire:key="status-opt-{{ $statusKey }}" class="flex items-start gap-2.5 rounded-lg border border-[var(--nb-border)] px-3 py-2 text-sm {{ $isBlockedEmpty ? 'opacity-60' : 'cursor-pointer hover:bg-[var(--nb-surface-muted)]' }}">
                                    <input
                                        type="checkbox"
                                        wire:click="toggleNextStatus('{{ $statusKey }}')"
                                        @checked($selectedNextStatus === $statusKey)
                                        @disabled($isBlockedEmpty)
                                        class="mt-0.5 rounded border-[var(--nb-border)]"
                                    />
                                    <span class="min-w-0 flex-1">
                                        <span class="font-medium text-[var(--nb-text-primary)]">{{ $statusLabel }}</span>
                                        @if ($isBlockedEmpty)
                                            <span class="block text-xs text-danger">Add products first</span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach

                            @if ($selectedNextStatus === 'delivery_failed')
                                <select wire:model="failureReason" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs">
                                    @foreach ($failureReasons as $val => $label)
                                        <option value="{{ $val }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            @endif

                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Note (optional)</label>
                                <textarea
                                    wire:model="statusNote"
                                    maxlength="500"
                                    rows="2"
                                    placeholder="Internal note for this status change..."
                                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs"
                                ></textarea>
                                @error('statusNote') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                @error('status') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>

                            <x-admin.button
                                wire:key="btn-update-status-{{ $selectedNextStatus === '' ? 'off' : 'on' }}"
                                wire:click="updateStatusWithNote"
                                wire:loading.class="opacity-60 pointer-events-none"
                                wire:target="updateStatusWithNote"
                                variant="primary"
                                size="sm"
                                class="w-full"
                                :disabled="$selectedNextStatus === ''"
                                data-testid="btn-update-status-note"
                            >
                                <span wire:loading.remove wire:target="updateStatusWithNote">Update status</span>
                                <span wire:loading wire:target="updateStatusWithNote">Updating…</span>
                            </x-admin.button>
                        </div>
                    @endif

                    @can('cancel', $order)
                        @if ($order->isCancellable())
                            @php $hasOperationalAction = true; @endphp
                            <div class="mt-3 border-t border-[var(--nb-border)] pt-3 space-y-2">
                                <input type="text" wire:model="cancelReason" placeholder="Cancellation reason..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs" />
                                <x-admin.button wire:click="cancelOrder" variant="danger" size="sm" class="w-full">Cancel Order</x-admin.button>
                            </div>
                        @endif
                    @endcan

                    @if (! $hasOperationalAction)
                        <p class="text-xs text-[var(--nb-text-secondary)]">No further fulfillment or cancellation actions are available in the current terminal/refunded state.</p>
                    @endif
                </div>
            </x-admin.card>

            @if ($order->statusNotes->isNotEmpty())
                <x-admin.card title="Status Notes" subtitle="Internal only — hidden from customers and partners">
                    <div class="space-y-2.5 text-xs" data-testid="order-status-notes-list">
                        @foreach ($order->statusNotes as $sNote)
                            <div class="border-b border-[var(--nb-border)] pb-2 last:border-b-0 last:pb-0">
                                <div class="font-medium text-[var(--nb-text-primary)]">
                                    {{ ucwords(str_replace('_', ' ', (string) ($sNote->from_status ?? 'none'))) }}
                                    →
                                    {{ ucwords(str_replace('_', ' ', (string) $sNote->to_status)) }}
                                    · {{ $sNote->created_at?->setTimezone('Asia/Kolkata')->format('j M Y, g:i A') }}
                                    · by {{ $sNote->author?->name ?? 'System' }}
                                </div>
                                <p class="mt-0.5 text-[var(--nb-text-secondary)]">{{ $sNote->note }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-admin.card>
            @endif

            <x-admin.card title="Activity Timeline" subtitle="Status, reservation, and assignment history">
                <div class="max-h-72 space-y-2.5 overflow-y-auto text-xs">
                    @foreach ($order->statusHistories as $hist)
                        <div class="border-b border-[var(--nb-border)] pb-2">
                            <div class="font-medium text-[var(--nb-text-primary)]">[{{ $hist->dimension }}] {{ $hist->from_status ?? 'none' }} → {{ $hist->to_status }}</div>
                            <div class="text-[var(--nb-text-secondary)]">{{ $hist->reason }} • {{ $hist->created_at?->setTimezone('Asia/Kolkata')->format('j M Y, g:i A') }}</div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>
        </div>
    </div>

    @if ($showAddProductModal && $canEditSubscriptionItems)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true" aria-label="Add product to subscription order">
            <div class="w-full max-w-lg rounded-2xl border border-[var(--nb-border)] bg-card p-5 shadow-xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-primary">Add product</h3>
                    <button type="button" wire:click="closeAddProductModal" class="rounded-full p-1 text-outline hover:bg-surface-container-low" aria-label="Close">
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search active products</label>
                    <input
                        type="text"
                        wire:model.live.debounce.250ms="addProductSearch"
                        placeholder="Type product name..."
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm"
                    />
                    <div class="mt-2 max-h-44 overflow-y-auto divide-y divide-[var(--nb-border)] rounded-lg border border-[var(--nb-border)]">
                        @forelse ($searchProducts as $sp)
                            <button
                                type="button"
                                wire:click="selectAddProduct({{ $sp->id }})"
                                class="flex w-full items-center justify-between px-3 py-2 text-left text-sm {{ $addProductId === $sp->id ? 'bg-surface-container font-semibold text-primary' : 'hover:bg-surface-container-low' }}"
                            >
                                <span>{{ $sp->name }}</span>
                                <span class="text-xs text-outline">{{ $sp->unit_of_measure }}</span>
                            </button>
                        @empty
                            <p class="px-3 py-2 text-xs text-outline">No active products found.</p>
                        @endforelse
                    </div>
                    @error('addProductId') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>

                @if ($selectedProductPackages->isNotEmpty())
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Package / Variant</label>
                        <select wire:model="addPackageId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                            @foreach ($selectedProductPackages as $pkg)
                                <option value="{{ $pkg->id }}">{{ $pkg->label() }} — ₹{{ number_format(($pkg->selling_price_paise ?? 0) / 100, 2) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Quantity</label>
                    <input
                        type="number"
                        step="0.25"
                        min="0.25"
                        wire:model="addQuantity"
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm"
                    />
                    @error('addQuantity') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    @error('quantity') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-admin.button type="button" wire:click="closeAddProductModal" variant="secondary" size="sm">Cancel</x-admin.button>
                    <x-admin.button type="button" wire:click="addProductToOrder" wire:loading.attr="disabled" variant="primary" size="sm">
                        <span wire:loading.remove wire:target="addProductToOrder"><span class="btn-inner">Add to order</span></span>
                        <span wire:loading wire:target="addProductToOrder"><span class="btn-inner">Adding…</span></span>
                    </x-admin.button>
                </div>
            </div>
        </div>
    @endif
</div>
