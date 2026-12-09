<div class="space-y-6">
    <x-admin.page-header
        title="Order {{ $order->order_code }}"
        subtitle="{{ $order->customerProfile?->user?->name ?? 'Customer' }} • {{ $order->serviceArea?->area?->city?->name }} / {{ $order->serviceArea?->area?->name }}"
    >
        <x-slot:actions>
            <x-admin.button href="{{ route('admin.orders.index') }}" variant="secondary" size="sm">Back to Orders</x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    @if ($errors->any())
        <x-admin.alert variant="danger">
            <ul class="list-disc pl-4 text-xs">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </x-admin.alert>
    @endif

    {{-- 4 Independent Status Dimensions --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Order Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->order_status->badgeColor()">{{ $order->order_status->label() }}</x-admin.badge></div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Payment Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->payment_status->badgeColor()">{{ $order->payment_status->label() }}</x-admin.badge></div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Reservation Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->reservation_status->badgeColor()">{{ $order->reservation_status->label() }}</x-admin.badge></div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Status</div>
            <div class="mt-2"><x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></div>
        </x-admin.card>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Left 2 columns --}}
        <div class="space-y-6 lg:col-span-2">
            {{-- Items & Totals --}}
            <x-admin.card title="Order Items & Totals">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                        <thead class="text-left text-xs uppercase text-[var(--nb-text-secondary)]">
                            <tr>
                                <th class="py-2 pr-4">Product</th>
                                <th class="py-2 pr-4">Unit Price</th>
                                <th class="py-2 pr-4">Qty</th>
                                <th class="py-2 text-right">Line Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--nb-border)]">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="py-2 pr-4">
                                        <div class="font-medium text-[var(--nb-text-primary)]">{{ $item->product_name_snapshot }}</div>
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $item->unit_quantity_snapshot }} {{ $item->unit_of_measure_snapshot }}</div>
                                    </td>
                                    <td class="py-2 pr-4">₹{{ number_format($item->unit_price_paise / 100, 2) }}</td>
                                    <td class="py-2 pr-4">{{ $item->quantity }}</td>
                                    <td class="py-2 text-right font-medium">₹{{ number_format($item->line_subtotal_paise / 100, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 space-y-1 border-t border-[var(--nb-border)] pt-3 text-sm">
                    <div class="flex justify-between"><span>Subtotal</span><span>₹{{ number_format($order->subtotal_paise / 100, 2) }}</span></div>
                    <div class="flex justify-between"><span>Discount</span><span>-₹{{ number_format($order->discount_paise / 100, 2) }}</span></div>
                    <div class="flex justify-between"><span>Delivery Charge</span><span>₹{{ number_format($order->delivery_charge_paise / 100, 2) }}</span></div>
                    <div class="flex justify-between font-bold text-[var(--nb-text-primary)]"><span>Payable Amount</span><span>₹{{ number_format($order->payable_amount_paise / 100, 2) }}</span></div>
                </div>
            </x-admin.card>

            {{-- Sandbox Payment & Reconciliation --}}
            <x-admin.card title="Payments (Prepaid Sandbox)">
                @if ($order->payment_status->value !== 'paid' && $order->order_status->value !== 'cancelled')
                    @can('update', $order)
                        <div class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3 md:items-end">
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
                                <x-admin.button wire:click="processSandboxPayment" variant="primary" size="sm">Process Sandbox Payment</x-admin.button>
                            </div>
                        </div>
                    @endcan
                @endif

                <div class="space-y-2 text-sm">
                    @forelse ($order->payments as $payment)
                        <div class="rounded-lg border border-[var(--nb-border)] p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium">{{ $payment->payment_reference }} ({{ $payment->payment_method->label() }})</span>
                                <span class="text-xs font-semibold uppercase">{{ $payment->status->label() }}</span>
                            </div>
                            <div class="mt-1 text-xs text-[var(--nb-text-secondary)]">
                                Expected: ₹{{ number_format($payment->expected_amount_paise / 100, 2) }} • Captured: ₹{{ number_format($payment->captured_amount_paise / 100, 2) }}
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
                <x-admin.card title="Return Case {{ $order->orderReturn->return_code }} ({{ $order->orderReturn->status->label() }})">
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
            <x-admin.card title="Refunds">
                @if ($order->payment_status->value === 'paid' || $order->payment_status->value === 'partially_refunded')
                    @can('refunds.create')
                        <div class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3 md:items-end">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Amount (₹)</label>
                                <input type="text" wire:model="refundAmountRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Reason</label>
                                <input type="text" wire:model="refundReason" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm" />
                            </div>
                            <div>
                                <x-admin.button wire:click="requestRefund" variant="secondary" size="sm">Request Refund</x-admin.button>
                            </div>
                        </div>
                    @endcan
                @endif

                <div class="space-y-2 text-sm">
                    @forelse ($order->refunds as $refund)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--nb-border)] p-3">
                            <div>
                                <div class="font-medium">{{ $refund->refund_reference }} — ₹{{ number_format($refund->amount_paise / 100, 2) }}</div>
                                <div class="text-xs text-[var(--nb-text-secondary)]">{{ $refund->trigger_type }} • {{ $refund->reason }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-admin.badge :variant="$refund->status->badgeColor()">{{ $refund->status->label() }}</x-admin.badge>
                                @can('refunds.approve')
                                    @if (in_array($refund->status->value, ['pending', 'approved', 'failed'], true))
                                        <x-admin.button wire:click="approveRefund({{ $refund->id }})" variant="primary" size="sm">Approve & Process</x-admin.button>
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

        {{-- Right column: Assignments, Fulfillment & Histories --}}
        <div class="space-y-6">
            <x-admin.card title="Store & Partner Assignment">
                <div class="space-y-4 text-sm">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Assigned Local Store</label>
                        <select wire:model="selectedStoreId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                            <option value="">Select store...</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                        @can('assignDelivery', $order)
                            <div class="mt-2 flex gap-2">
                                <x-admin.button wire:click="assignStore(false)" variant="secondary" size="sm">Assign Store</x-admin.button>
                                <x-admin.button wire:click="assignStore(true)" variant="secondary" size="sm">Auto-Assign</x-admin.button>
                            </div>
                        @endcan
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Assigned Delivery Partner</label>
                        <select wire:model="selectedPartnerId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm">
                            <option value="">Select partner...</option>
                            @foreach ($partners as $partner)
                                <option value="{{ $partner->id }}">{{ $partner->user?->name }} ({{ $partner->partner_code }})</option>
                            @endforeach
                        </select>
                        @can('assignDelivery', $order)
                            <div class="mt-2 flex gap-2">
                                <x-admin.button wire:click="assignPartner(false)" variant="secondary" size="sm">Assign Partner</x-admin.button>
                                <x-admin.button wire:click="assignPartner(true)" variant="secondary" size="sm">Auto-Assign</x-admin.button>
                            </div>
                        @endcan
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Fulfillment & Delivery Actions">
                <div class="space-y-2">
                    @can('update', $order)
                        @if ($order->order_status->value === 'placed')
                            <x-admin.button wire:click="confirmOrder" variant="primary" size="sm" class="w-full">Confirm & Reserve Inventory</x-admin.button>
                        @endif
                        @if ($order->order_status->value === 'confirmed')
                            <x-admin.button wire:click="startPacking" variant="primary" size="sm" class="w-full">Start Packing</x-admin.button>
                        @endif
                        @if ($order->order_status->value === 'packing')
                            <x-admin.button wire:click="markReadyForDispatch" variant="primary" size="sm" class="w-full">Mark Ready for Dispatch</x-admin.button>
                        @endif
                        @if ($order->order_status->value === 'ready_for_dispatch' && $order->delivery_status->value === 'partner_assigned')
                            <x-admin.button wire:click="dispatchOrder" variant="primary" size="sm" class="w-full">Dispatch Order (Deduct Stock)</x-admin.button>
                        @endif
                        @if ($order->delivery_status->value === 'out_for_delivery')
                            <input type="text" wire:model="deliveryNotes" placeholder="Delivery notes..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs" />
                            <x-admin.button wire:click="markDelivered" variant="primary" size="sm" class="w-full">Mark Delivered</x-admin.button>
                            <select wire:model="failureReason" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs">
                                @foreach ($failureReasons as $val => $label)
                                    <option value="{{ $val }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-admin.button wire:click="markDeliveryFailed" variant="secondary" size="sm" class="w-full">Mark Delivery Failed</x-admin.button>
                        @endif
                        @if ($order->delivery_status->value === 'delivery_failed')
                            <x-admin.button wire:click="reattemptDelivery" variant="secondary" size="sm" class="w-full">Reattempt Delivery</x-admin.button>
                            <x-admin.button wire:click="initiateReturnToStore" variant="secondary" size="sm" class="w-full">Initiate Return to Store</x-admin.button>
                        @endif
                    @endcan

                    @can('cancel', $order)
                        @if ($order->isCancellable())
                            <div class="mt-4 border-t border-[var(--nb-border)] pt-3 space-y-2">
                                <input type="text" wire:model="cancelReason" placeholder="Cancellation reason..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs" />
                                <x-admin.button wire:click="cancelOrder" variant="danger" size="sm" class="w-full">Cancel Order</x-admin.button>
                            </div>
                        @endif
                    @endcan
                </div>
            </x-admin.card>

            <x-admin.card title="Status History">
                <div class="max-h-64 space-y-2 overflow-y-auto text-xs">
                    @foreach ($order->statusHistories as $hist)
                        <div class="border-b border-[var(--nb-border)] pb-2">
                            <div class="font-medium text-[var(--nb-text-primary)]">[{{ $hist->dimension }}] {{ $hist->from_status ?? 'none' }} -> {{ $hist->to_status }}</div>
                            <div class="text-[var(--nb-text-secondary)]">{{ $hist->reason }} • {{ $hist->created_at?->format('d M H:i') }}</div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>
        </div>
    </div>
</div>
