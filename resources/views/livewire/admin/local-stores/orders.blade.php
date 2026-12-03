<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Store Orders Workspace — {{ $store->name }}</h1>
            <p class="font-body-md text-on-surface-variant">
                Path B fulfillment hub (<span class="font-data-mono font-semibold text-primary">{{ $store->store_code }}</span>) • Mode: <strong>{{ $store->partner_assignment_mode?->label() }}</strong>
            </p>
        </div>
        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.local-stores.show', $store)">Store Details</x-admin.button>
    </div>

    <div class="bg-card rounded-card border border-card-border p-8 shadow-card">
        <x-admin.empty-state
            icon="receipt_long"
            title="No orders assigned to this store yet"
            description="Orders routed via Path B (Local Store Assignment) will appear here for automatic or manual assignment to your {{ $store->activePartnerLinks->count() }} linked delivery partner(s) once the Orders module is active."
        />
    </div>
</div>
