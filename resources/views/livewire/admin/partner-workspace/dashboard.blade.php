<div class="space-y-5 max-w-4xl mx-auto">
    @if ($partner === null)
        <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="font-title-lg text-primary">Partner Workspace (Super Admin View)</h1>
                    <p class="text-body-sm text-on-surface-variant mt-1">
                        You are viewing the Delivery Partner Workspace as Super Admin with no attached delivery-partner profile.
                    </p>
                </div>
                <x-admin.button variant="outline" size="sm" icon="handshake" :href="route('admin.delivery-partners.index')">All Delivery Partners</x-admin.button>
            </div>
        </div>
    @else
    @php
        $photoUrl = $media->urlFor($partner->profile_photo_path);
        $activeStore = $partner->activeStoreLink?->localStore;
    @endphp

    <!-- Partner Header -->
    <div class="bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3.5">
            @if ($photoUrl)
                <img src="{{ $photoUrl }}" alt="{{ $partner->user->name }}" class="h-12 w-12 rounded-full object-cover border border-border-subtle shrink-0" />
            @else
                <div class="h-12 w-12 rounded-full bg-surface-subtle border border-border-subtle flex items-center justify-center text-secondary font-bold text-base shrink-0">
                    {{ strtoupper(substr($partner->user->name, 0, 2)) }}
                </div>
            @endif
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="font-title-lg text-primary truncate">{{ $partner->user->name }}</h1>
                    <x-admin.badge :variant="$partner->is_active ? 'ready' : 'neutral'" :dot="true">
                        {{ $partner->is_active ? 'Active' : 'Inactive' }}
                    </x-admin.badge>
                </div>
                <p class="font-data-mono text-body-sm text-outline truncate">{{ $partner->partner_code }} • {{ $partner->vehicle_type?->label() }}</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-admin.button variant="outline" size="sm" icon="person" :href="route('admin.partner.profile')">Profile</x-admin.button>
            <x-admin.button variant="outline" size="sm" icon="local_shipping" :href="route('admin.partner.deliveries')">Deliveries</x-admin.button>
            <x-admin.button variant="outline" size="sm" icon="history" :href="route('admin.partner.history')">History</x-admin.button>
        </div>
    </div>

    <!-- Availability Control -->
    <div class="bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-title-md text-primary">My Availability</h2>
                <p class="text-body-sm text-on-surface-variant">Control whether you are currently available for dispatch assignment.</p>
            </div>
            <x-admin.badge :variant="$partner->availability_status?->badgeVariant() ?? 'neutral'">
                {{ $partner->availability_status?->label() }}
            </x-admin.badge>
        </div>

        @can('manageAvailability', $partner)
            <form wire:submit="updateAvailability" class="flex flex-col sm:flex-row gap-3 sm:items-end">
                <div class="flex-1">
                    <label for="partner_availability" class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1.5">Availability Status</label>
                    <select id="partner_availability" wire:model="availability_status" class="w-full px-3.5 py-2.5 rounded-control bg-surface border border-border-subtle text-body-md text-primary">
                        @foreach ($availabilityOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <x-admin.button type="submit" variant="primary" :disabled="! $partner->is_active">Update Availability</x-admin.button>
            </form>
            @error('availability_status') <p class="text-error text-body-sm">{{ $message }}</p> @enderror
            @if (! $partner->is_active)
                <p class="text-body-sm text-warning">Your delivery partner profile is currently inactive. Contact an administrator to reactivate your profile.</p>
            @endif
        @endcan
    </div>

    <!-- Quick Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-card rounded-card border border-card-border p-4 sm:p-5 shadow-card space-y-2">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Operating Mode</span>
            @if ($activeStore)
                <div class="font-semibold text-primary">{{ $activeStore->name }}</div>
                <p class="text-body-sm text-on-surface-variant font-data-mono">{{ $activeStore->store_code }}</p>
            @else
                <div class="font-semibold text-primary">Independent Partner</div>
                <p class="text-body-sm text-on-surface-variant">
                    Direct Auto-Assign: <span class="font-semibold text-primary">{{ $partner->auto_assign_enabled ? 'Enabled' : 'Disabled' }}</span>
                </p>
            @endif
        </div>

        <div class="bg-card rounded-card border border-card-border p-4 sm:p-5 shadow-card space-y-2">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Assigned Service Areas</span>
            @if ($partner->serviceAreas->isEmpty())
                <p class="text-body-sm text-on-surface-variant">No service areas assigned yet.</p>
            @else
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($partner->serviceAreas as $sa)
                        <x-admin.badge variant="neutral">{{ $sa->name }} ({{ $sa->pincode }})</x-admin.badge>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- Phase 7+ Deliveries Placeholder -->
    <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="font-title-md text-primary">Assigned Deliveries</h2>
            <p class="text-body-sm text-on-surface-variant mt-1">Order and delivery execution workflows will appear here starting in Phase 7.</p>
        </div>
        <x-admin.button variant="outline" size="sm" :href="route('admin.partner.deliveries')">View Deliveries</x-admin.button>
    </div>
    @endif
</div>
