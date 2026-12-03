<div class="space-y-6">
    @php
        $photoUrl = $media->urlFor($partner->profile_photo_path);
        $activeStore = $partner->activeStoreLink?->localStore;
    @endphp

    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="flex items-center gap-4">
            @if ($photoUrl)
                <img src="{{ $photoUrl }}" alt="{{ $partner->user->name }}" class="h-14 w-14 rounded-full object-cover border border-border-subtle" />
            @else
                <div class="h-14 w-14 rounded-full bg-surface-subtle border border-border-subtle flex items-center justify-center text-secondary font-bold text-lg">
                    {{ strtoupper(substr($partner->user->name, 0, 2)) }}
                </div>
            @endif
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="font-headline-lg text-primary">{{ $partner->user->name }}</h1>
                    <x-admin.badge :variant="$partner->is_active ? 'ready' : 'neutral'" :dot="true">
                        {{ $partner->is_active ? 'Profile Active' : 'Profile Inactive' }}
                    </x-admin.badge>
                    <x-admin.badge :variant="$partner->availability_status?->badgeVariant() ?? 'neutral'">
                        {{ $partner->availability_status?->label() }}
                    </x-admin.badge>
                </div>
                <p class="font-data-mono text-body-sm text-outline">{{ $partner->partner_code }} • {{ $partner->vehicle_type?->label() }} ({{ $partner->vehicle_registration_number }})</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.delivery-partners.index')">All Partners</x-admin.button>
            @can('update', $partner)
                <x-admin.button variant="primary" icon="edit" :href="route('admin.delivery-partners.edit', $partner)">Edit Partner</x-admin.button>
            @endcan
            @can('toggleStatus', $partner)
                <x-admin.button :variant="$partner->is_active ? 'outline' : 'secondary'" wire:click="toggleStatus">
                    {{ $partner->is_active ? 'Deactivate Profile' : 'Activate Profile' }}
                </x-admin.button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-8 space-y-6">
            <!-- Personal & Vehicle Details -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Mobile & Email (Canonical User)</span>
                    <span class="font-data-mono text-primary block">{{ $partner->user->mobile_number ?? '—' }}</span>
                    <span class="text-body-sm text-on-surface-variant">{{ $partner->user->email }}</span>
                </div>
                <div>
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Global Account Status</span>
                    <span class="font-semibold text-primary">{{ ucfirst($partner->user->account_status->value) }}</span>
                </div>
                <div>
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Vehicle & Registration</span>
                    <span class="font-semibold text-primary">{{ $partner->vehicle_type?->label() }} — <span class="font-data-mono">{{ $partner->vehicle_registration_number }}</span></span>
                </div>
                <div>
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Joining Date</span>
                    <span class="text-primary">{{ $partner->joining_date?->format('d M Y') ?? '—' }}</span>
                </div>
                @if ($partner->address)
                    <div class="sm:col-span-2">
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Address</span>
                        <p class="text-body-md text-on-surface">{{ $partner->address }}</p>
                    </div>
                @endif
            </div>

            <!-- Linked Store & History -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <h2 class="font-title-md text-primary">Linked Local Store</h2>
                @if ($activeStore)
                    <div class="p-3.5 rounded-control bg-surface-subtle border border-border-subtle flex items-center justify-between">
                        <div>
                            <a href="{{ route('admin.local-stores.show', $activeStore) }}" class="font-semibold text-secondary hover:underline">{{ $activeStore->name }}</a>
                            <span class="font-data-mono text-body-sm text-outline block">{{ $activeStore->store_code }} • Linked {{ $partner->activeStoreLink->linked_at?->format('d M Y') }}</span>
                        </div>
                        <x-admin.badge variant="success">Active Store Link</x-admin.badge>
                    </div>
                @else
                    <p class="text-body-md text-on-surface-variant">Currently unlinked (Independent partner).</p>
                @endif

                @if ($partner->storeLinks->where('is_active', false)->count() > 0)
                    <div class="pt-3 border-t border-border-subtle">
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-2">Previous Store Links</span>
                        <div class="space-y-1.5 text-body-sm text-on-surface-variant">
                            @foreach ($partner->storeLinks->where('is_active', false) as $hist)
                                <div>{{ $hist->localStore?->name }} ({{ $hist->linked_at?->format('d M Y') }} → {{ $hist->unlinked_at?->format('d M Y') }})</div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <!-- Coverage -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <h2 class="font-title-md text-primary">Service-Area Coverage ({{ $partner->serviceAreas->count() }})</h2>
                @if ($partner->serviceAreas->count() > 0)
                    <div class="flex flex-wrap gap-2">
                        @foreach ($partner->serviceAreas as $sa)
                            <span class="inline-flex items-center gap-1.5 rounded-pill px-3 py-1 bg-surface-subtle border border-border-subtle text-body-sm">
                                <span class="font-data-mono font-bold text-primary">{{ $sa->pincode }}</span>
                                <span class="text-outline">{{ $sa->area?->name }}</span>
                            </span>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state icon="near_me" title="No coverage assigned" description="Edit partner to assign active service areas." />
                @endif
            </div>

            <!-- Delivery History Shell (No fabricated metrics) -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <h2 class="font-title-md text-primary">Delivery History</h2>
                <x-admin.empty-state
                    icon="local_shipping"
                    title="No delivery records yet"
                    description="Completed and active deliveries assigned to this partner will appear here once the Orders & Delivery modules are integrated."
                />
            </div>
        </div>

        <!-- Right Sidebar: Availability & Auto-Assign -->
        <div class="lg:col-span-4 space-y-6">
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Availability & Auto-Assign</h2>

                @can('manageAvailability', $partner)
                    <form wire:submit="updateAvailability" class="space-y-3">
                        <x-admin.select label="Operational Availability" name="availability_status" wire:model="availability_status" :options="$availabilityOptions" />
                        <x-admin.button type="submit" variant="primary" size="sm" class="w-full">Update Availability</x-admin.button>
                    </form>
                @endcan

                @can('manageAssignmentSettings', $partner)
                    <div class="pt-3 border-t border-border-subtle flex items-center justify-between">
                        <div>
                            <span class="font-semibold text-primary block">Independent Auto-Assign</span>
                            <span class="text-body-sm text-outline">Only applies when unlinked</span>
                        </div>
                        <x-admin.button size="xs" :variant="$partner->auto_assign_enabled ? 'secondary' : 'outline'" wire:click="toggleAutoAssign">
                            {{ $partner->auto_assign_enabled ? 'ON' : 'OFF' }}
                        </x-admin.button>
                    </div>
                @endcan
            </div>

            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Activity History</h2>
                @if ($auditLogs->count() > 0)
                    <div class="space-y-2 text-body-sm max-h-64 overflow-y-auto">
                        @foreach ($auditLogs as $log)
                            <div class="pb-2 border-b border-border-subtle/60 last:border-0">
                                <div class="font-semibold text-primary">{{ $log->action }}</div>
                                <div class="text-outline">{{ $log->actor?->name ?? 'System' }} • {{ $log->created_at?->diffForHumans() }}</div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-body-sm text-outline">No activity recorded yet.</p>
                @endif
            </div>
        </div>
    </div>
</div>
