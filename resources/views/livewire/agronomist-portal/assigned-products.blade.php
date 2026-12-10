<div class="space-y-6">
    <x-admin.page-header
        title="Assigned Products"
        subtitle="Inspect assigned products, review nutrition & highlights, and submit your verification decision."
    />

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Product name or SKU..."
                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Status</label>
                <select wire:model.live="statusFilter" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Statuses</option>
                    @foreach ($statusOptions as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($verifications->isEmpty())
            <x-admin.empty-state
                icon="inventory_2"
                title="No assigned products"
                description="Products assigned to you by an administrator will appear here."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Assigned</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($verifications as $ver)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[var(--nb-text-primary)]">{{ $ver->product?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $ver->product?->sku }}</div>
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $ver->product?->category?->name ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$ver->status->badgeColor()">{{ $ver->status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    {{ $ver->assigned_at?->format('d M Y') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <x-admin.button href="{{ route('agronomist.products.review', $ver) }}" :variant="$ver->status->isActionableByAgronomist() ? 'primary' : 'secondary'" size="sm">
                                        {{ $ver->status->isActionableByAgronomist() ? 'Review & Submit' : 'View Details' }}
                                    </x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $verifications->links() }}
            </div>
        @endif
    </x-admin.card>
</div>
