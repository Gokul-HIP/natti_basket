<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">Delivery Details</h1>
            <p class="font-data-mono text-body-sm text-outline">Ref: {{ $deliveryReference }}</p>
        </div>
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.partner.deliveries')">All Deliveries</x-admin.button>
    </div>

    <div class="bg-card rounded-card border border-card-border p-8 shadow-card text-center space-y-3">
        <h2 class="font-title-md text-primary">No Delivery Record Available Yet</h2>
        <p class="text-body-sm text-on-surface-variant max-w-lg mx-auto">
            Order delivery records are introduced in Phase 7+. Reference <span class="font-data-mono">{{ $deliveryReference }}</span> cannot be loaded before order execution is enabled.
        </p>
    </div>
</div>
