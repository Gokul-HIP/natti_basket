<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">Store Linkage &amp; Activity History</h1>
            @if ($partner)
                <p class="text-body-sm text-on-surface-variant">{{ $partner->user->name }} • <span class="font-data-mono">{{ $partner->partner_code }}</span></p>
            @else
                <p class="text-body-sm text-on-surface-variant">Super Admin View</p>
            @endif
        </div>
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.partner.dashboard')">Back to Workspace</x-admin.button>
    </div>

    <div class="bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-4">
        <h2 class="font-title-md text-primary">Store Relationship History</h2>
        @if (! $partner || $partner->storeLinks->isEmpty())
            <p class="text-body-sm text-on-surface-variant">No store link history recorded yet.</p>
        @else
            <div class="space-y-2.5">
                @foreach ($partner->storeLinks as $link)
                    <div class="p-3.5 rounded-control bg-surface-subtle border border-border-subtle flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <div class="font-semibold text-primary">{{ $link->localStore?->name ?? 'Store #' . $link->local_store_id }}</div>
                            <div class="font-data-mono text-body-sm text-outline">
                                Linked {{ $link->linked_at?->format('d M Y, H:i') }}
                                @if ($link->unlinked_at)
                                    • Unlinked {{ $link->unlinked_at->format('d M Y, H:i') }}
                                @endif
                            </div>
                            @if ($link->unlink_reason)
                                <p class="text-body-sm text-on-surface-variant mt-1">Reason: {{ $link->unlink_reason }}</p>
                            @endif
                        </div>
                        <x-admin.badge :variant="$link->is_active ? 'ready' : 'neutral'">
                            {{ $link->is_active ? 'Active Link' : 'Historical' }}
                        </x-admin.badge>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-2">
        <h2 class="font-title-md text-primary">Completed Deliveries History</h2>
        <p class="text-body-sm text-on-surface-variant">Completed delivery history will populate here once Phase 7+ order execution is active.</p>
    </div>
</div>
