<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">Assigned Deliveries</h1>
            @if ($partner)
                <p class="text-body-sm text-on-surface-variant">{{ $partner->user->name }} • <span class="font-data-mono">{{ $partner->partner_code }}</span></p>
            @else
                <p class="text-body-sm text-on-surface-variant">Super Admin View</p>
            @endif
        </div>
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.partner.dashboard')">Back to Workspace</x-admin.button>
    </div>

    <div class="bg-card rounded-card border border-card-border p-8 shadow-card text-center space-y-3">
        <div class="mx-auto h-12 w-12 rounded-full bg-surface-subtle border border-border-subtle flex items-center justify-center text-outline">
            <span class="material-symbols-outlined text-2xl">local_shipping</span>
        </div>
        <h2 class="font-title-md text-primary">Delivery Execution Arrives in Phase 7+</h2>
        <p class="text-body-sm text-on-surface-variant max-w-lg mx-auto">
            Your partner profile, availability, store linkage, and service-area eligibility are ready. Active order assignments and live delivery execution will appear here once Phase 7+ order dispatch is enabled.
        </p>
    </div>
</div>
