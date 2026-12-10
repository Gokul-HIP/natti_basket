<div class="space-y-6">
    <x-admin.page-header
        title="Welcome, {{ $agronomist->name }}"
        subtitle="{{ $agronomist->qualification }} • {{ $agronomist->agronomist_code }}"
    >
        <x-admin.button href="{{ route('agronomist.products.index') }}" variant="primary" icon="inventory_2">
            View Assigned Products
        </x-admin.button>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.stat-card label="Pending My Review" :value="(string) $actionableCount" icon="pending_actions" />
        <x-admin.stat-card label="Awaiting Admin Decision" :value="(string) $awaitingAdminCount" icon="hourglass_top" />
        <x-admin.stat-card label="Admin Approved" :value="(string) $approvedCount" icon="verified" />
        <x-admin.stat-card label="Returned by Admin" :value="(string) $returnedCount" icon="assignment_return" />
    </div>

    <x-admin.card title="Assigned Products Requiring Review" :padding="false">
        @if ($recentAssigned->isEmpty())
            <x-admin.empty-state
                icon="task_alt"
                title="All caught up"
                description="You have no assigned or returned products awaiting review right now."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Assigned Date</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($recentAssigned as $ver)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[var(--nb-text-primary)]">{{ $ver->product?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $ver->product?->sku }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$ver->status->badgeColor()">{{ $ver->status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    {{ $ver->assigned_at?->format('d M Y') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <x-admin.button href="{{ route('agronomist.products.review', $ver) }}" variant="primary" size="sm">
                                        Review Product
                                    </x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>
</div>
