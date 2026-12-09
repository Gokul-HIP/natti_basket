<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="font-headline-lg text-primary font-data-mono">{{ $transfer->transfer_code }}</h1>
                <x-admin.badge :variant="$transfer->status?->badgeVariant() ?? 'neutral'">{{ $transfer->status?->label() }}</x-admin.badge>
            </div>
            <p class="text-body-sm text-on-surface-variant mt-1">
                {{ $transfer->fromStore?->name }} ({{ $transfer->fromStore?->store_code }}) → {{ $transfer->toStore?->name }} ({{ $transfer->toStore?->store_code }})
            </p>
        </div>
        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.inventory.transfers')">All Transfers</x-admin.button>
    </div>

    @error('transferAction') <div class="p-3 rounded-control bg-error/10 border border-error text-error text-body-sm">{{ $message }}</div> @enderror

    <!-- Lifecycle Controls -->
    <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-wrap items-center gap-3">
        @if ($transfer->status === \App\Enums\InventoryTransferStatus::Pending)
            @can('approve', $transfer)
                <x-admin.button variant="primary" wire:click="approve">Approve Transfer</x-admin.button>
            @endcan
        @endif

        @if ($transfer->status === \App\Enums\InventoryTransferStatus::Approved)
            @can('dispatch', $transfer)
                <x-admin.button variant="primary" wire:click="dispatchTransfer">Dispatch Stock</x-admin.button>
            @endcan
        @endif

        @if (in_array($transfer->status, [\App\Enums\InventoryTransferStatus::Pending, \App\Enums\InventoryTransferStatus::Approved], true))
            <div class="flex flex-wrap items-center gap-2 ml-auto">
                <input type="text" wire:model="actionReason" placeholder="Reason for reject / cancel..." class="px-3 py-1.5 rounded-control bg-surface border border-border-subtle text-body-sm text-primary" />
                @if ($transfer->status === \App\Enums\InventoryTransferStatus::Pending)
                    @can('reject', $transfer)
                        <x-admin.button size="sm" variant="outline" wire:click="reject">Reject</x-admin.button>
                    @endcan
                @endif
                @can('cancel', $transfer)
                    <x-admin.button size="sm" variant="outline" wire:click="cancel">Cancel</x-admin.button>
                @endcan
            </div>
            @error('actionReason') <p class="text-error text-body-sm w-full">{{ $message }}</p> @enderror
        @endif
    </div>

    <!-- Item Accounting Table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-border-subtle bg-surface-subtle text-outline font-label-sm uppercase tracking-wider">
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3 text-right">Requested</th>
                    <th class="px-4 py-3 text-right">Dispatched</th>
                    <th class="px-4 py-3 text-right">Received</th>
                    <th class="px-4 py-3 text-right">Returned</th>
                    <th class="px-4 py-3 text-right">Lost</th>
                    <th class="px-4 py-3 text-right">Damaged</th>
                    <th class="px-4 py-3 text-right">Unresolved In-Transit</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle text-body-md">
                @foreach ($transfer->items as $item)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-primary">{{ $item->product?->name }}</div>
                            <div class="font-data-mono text-body-sm text-outline">{{ $item->product?->sku }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-data-mono">{{ $item->requested_quantity }}</td>
                        <td class="px-4 py-3 text-right font-data-mono">{{ $item->dispatched_quantity }}</td>
                        <td class="px-4 py-3 text-right font-data-mono text-ready font-semibold">{{ $item->received_quantity }}</td>
                        <td class="px-4 py-3 text-right font-data-mono">{{ $item->returned_quantity }}</td>
                        <td class="px-4 py-3 text-right font-data-mono text-error">{{ $item->lost_quantity }}</td>
                        <td class="px-4 py-3 text-right font-data-mono text-warning">{{ $item->damaged_quantity }}</td>
                        <td class="px-4 py-3 text-right font-data-mono font-bold text-primary">{{ $item->unresolvedInTransitQuantity() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Incremental Receipt Form -->
    @if (in_array($transfer->status, [\App\Enums\InventoryTransferStatus::Dispatched, \App\Enums\InventoryTransferStatus::PartiallyReceived], true))
        @can('receive', $transfer)
            <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
                <h2 class="font-title-md text-primary">Record Incremental Receipt (Destination Store)</h2>
                @error('receiveForm') <p class="text-error text-body-sm">{{ $message }}</p> @enderror

                <form wire:submit="submitReceipt" class="space-y-3">
                    @foreach ($transfer->items as $item)
                        @if ($item->unresolvedInTransitMilli() > 0)
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center p-3 rounded-control bg-surface-subtle border border-border-subtle">
                                <div>
                                    <div class="font-semibold text-primary">{{ $item->product?->name }}</div>
                                    <div class="font-data-mono text-body-sm text-outline">Unresolved: {{ $item->unresolvedInTransitQuantity() }}</div>
                                </div>
                                <div class="sm:col-span-2">
                                    <input type="text" wire:model="receiveQuantities.{{ $item->id }}" placeholder="Incremental quantity received" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary font-data-mono" />
                                </div>
                            </div>
                        @endif
                    @endforeach
                    <input type="text" wire:model="receiveNotes" placeholder="Receipt notes (optional)" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary" />
                    <x-admin.button type="submit" variant="primary">Confirm Physical Receipt</x-admin.button>
                </form>
            </div>
        @endcan
    @endif

    <!-- Multi-Step Discrepancy Reconciliation Form -->
    @if ($transfer->status === \App\Enums\InventoryTransferStatus::PartiallyReceived)
        @can('reconcile', $transfer)
            <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
                <h2 class="font-title-md text-primary">Reconcile Unresolved Discrepancy</h2>
                @error('reconcileForm') <p class="text-error text-body-sm">{{ $message }}</p> @enderror

                <form wire:submit="submitReconciliation" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Item</label>
                        <select wire:model="reconcileItemId" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                            <option value="">Select Item</option>
                            @foreach ($transfer->items as $item)
                                @if ($item->unresolvedInTransitMilli() > 0)
                                    <option value="{{ $item->id }}">{{ $item->product?->name }} ({{ $item->unresolvedInTransitQuantity() }} left)</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Disposition</label>
                        <select wire:model="reconcileDisposition" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                            @foreach ($dispositionOptions as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Quantity</label>
                        <input type="text" wire:model="reconcileQuantity" placeholder="Qty" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary font-data-mono" />
                    </div>
                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Reason</label>
                        <input type="text" wire:model="reconcileReason" placeholder="Reason..." class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary" />
                    </div>
                    <label class="sm:col-span-2 lg:col-span-3 flex items-center gap-2 text-body-sm text-primary">
                        <input type="checkbox" wire:model="reconcileConfirmReturn" class="rounded border-border-subtle" />
                        <span>Confirm physical return received at source store (required for Returned disposition)</span>
                    </label>
                    <x-admin.button type="submit" variant="primary">Record Disposition</x-admin.button>
                </form>
            </div>
        @endcan
    @endif

    <!-- Audit History: Receipts & Reconciliations -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-3">
            <h2 class="font-title-md text-primary">Receipt History</h2>
            @forelse ($transfer->receipts as $rec)
                <div class="p-3 rounded-control bg-surface-subtle border border-border-subtle text-body-sm">
                    <div class="flex justify-between font-semibold text-primary">
                        <span>{{ $rec->item?->product?->name }}</span>
                        <span class="font-data-mono">+{{ $rec->quantity }}</span>
                    </div>
                    <div class="text-outline mt-1">{{ $rec->receiver?->name ?? 'System' }} • {{ $rec->created_at?->format('d M Y H:i') }}</div>
                </div>
            @empty
                <p class="text-body-sm text-on-surface-variant">No receipts recorded yet.</p>
            @endforelse
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-3">
            <h2 class="font-title-md text-primary">Reconciliation History</h2>
            @forelse ($transfer->reconciliations as $recon)
                <div class="p-3 rounded-control bg-surface-subtle border border-border-subtle text-body-sm">
                    <div class="flex justify-between font-semibold text-primary">
                        <span>{{ $recon->item?->product?->name }} ({{ $recon->disposition_type?->label() }})</span>
                        <span class="font-data-mono">{{ $recon->quantity }}</span>
                    </div>
                    <div class="text-on-surface-variant mt-1">{{ $recon->reason }}</div>
                    <div class="text-outline mt-1">{{ $recon->reconciler?->name ?? 'System' }} • {{ $recon->created_at?->format('d M Y H:i') }}</div>
                </div>
            @empty
                <p class="text-body-sm text-on-surface-variant">No reconciliations recorded.</p>
            @endforelse
        </div>
    </div>
</div>
