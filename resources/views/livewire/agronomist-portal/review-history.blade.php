<div class="space-y-6">
    <x-admin.page-header
        title="Review History"
        subtitle="Complete history of products assigned to you and their admin review outcomes."
    />

    <x-admin.card>
        <div>
            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search Product</label>
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Product name or SKU..."
                class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
            />
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($records->isEmpty())
            <x-admin.empty-state
                icon="history"
                title="No review history"
                description="Your product verification history will appear here."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Submitted</th>
                            <th class="px-4 py-3">Admin Decision</th>
                            <th class="px-4 py-3">Remarks</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($records as $item)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[var(--nb-text-primary)]">{{ $item->product?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $item->product?->sku }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$item->status->badgeColor()">{{ $item->status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    {{ $item->submitted_by_agronomist_at?->format('d M Y') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    {{ $item->reviewed_at?->format('d M Y') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-primary)]">
                                    {{ $item->admin_remarks ?: ($item->agronomist_remarks ?: '—') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $records->links() }}
            </div>
        @endif
    </x-admin.card>
</div>
