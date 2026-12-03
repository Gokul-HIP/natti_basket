<div class="space-y-5 max-w-4xl mx-auto">
    @if ($partner === null)
        <div class="bg-card rounded-card border border-card-border p-6 shadow-card flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-headline-lg text-primary">Partner Profile (Super Admin View)</h1>
                <p class="text-body-sm text-on-surface-variant mt-1">No delivery-partner profile is attached to this Super Admin account.</p>
            </div>
            <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.partner.dashboard')">Back to Workspace</x-admin.button>
        </div>
    @else
    @php
        $photoUrl = $media->urlFor($partner->profile_photo_path);
        $activeStore = $partner->activeStoreLink?->localStore;
    @endphp

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">My Partner Profile</h1>
            <p class="font-data-mono text-body-sm text-outline">{{ $partner->partner_code }}</p>
        </div>
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.partner.dashboard')">Back to Workspace</x-admin.button>
    </div>

    <div class="bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-5">
        <div class="flex items-center gap-4">
            @if ($photoUrl)
                <img src="{{ $photoUrl }}" alt="{{ $partner->user->name }}" class="h-16 w-16 rounded-full object-cover border border-border-subtle shrink-0" />
            @else
                <div class="h-16 w-16 rounded-full bg-surface-subtle border border-border-subtle flex items-center justify-center text-secondary font-bold text-lg shrink-0">
                    {{ strtoupper(substr($partner->user->name, 0, 2)) }}
                </div>
            @endif
            <div class="min-w-0">
                <h2 class="font-title-lg text-primary truncate">{{ $partner->user->name }}</h2>
                <div class="flex flex-wrap gap-2 mt-1">
                    <x-admin.badge :variant="$partner->is_active ? 'ready' : 'neutral'" :dot="true">{{ $partner->is_active ? 'Profile Active' : 'Profile Inactive' }}</x-admin.badge>
                    <x-admin.badge :variant="$partner->availability_status?->badgeVariant() ?? 'neutral'">{{ $partner->availability_status?->label() }}</x-admin.badge>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 border-t border-border-subtle">
            <div>
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Mobile Number</span>
                <span class="font-data-mono text-primary">{{ $partner->user->mobile_number ?? '—' }}</span>
            </div>
            <div>
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Email</span>
                <span class="text-primary break-all">{{ $partner->user->email }}</span>
            </div>
            <div>
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Vehicle</span>
                <span class="text-primary">{{ $partner->vehicle_type?->label() }} — <span class="font-data-mono">{{ $partner->vehicle_registration_number }}</span></span>
            </div>
            <div>
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Joining Date</span>
                <span class="text-primary">{{ $partner->joining_date?->format('d M Y') ?? '—' }}</span>
            </div>
            <div>
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Linked Store</span>
                <span class="text-primary">{{ $activeStore ? "{$activeStore->name} ({$activeStore->store_code})" : 'Independent (No Store Link)' }}</span>
            </div>
            <div>
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Direct Auto-Assignment</span>
                <span class="text-primary">{{ $partner->auto_assign_enabled ? 'Enabled' : 'Disabled' }}</span>
            </div>
            @if ($partner->address)
                <div class="sm:col-span-2">
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Address</span>
                    <p class="text-body-md text-on-surface">{{ $partner->address }}</p>
                </div>
            @endif
        </div>
    </div>

    <div class="bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-3">
        <h2 class="font-title-md text-primary">Assigned Service Areas</h2>
        @if ($partner->serviceAreas->isEmpty())
            <p class="text-body-sm text-on-surface-variant">No service areas assigned.</p>
        @else
            <div class="flex flex-wrap gap-2">
                @foreach ($partner->serviceAreas as $sa)
                    <x-admin.badge variant="neutral">{{ $sa->name }} ({{ $sa->pincode }})</x-admin.badge>
                @endforeach
            </div>
        @endif
    </div>
    @endif
</div>
