<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <a href="{{ route('admin.local-stores.index') }}" class="hover:text-primary transition-colors">Local Stores</a>
                <span>/</span>
                <span class="font-semibold text-primary font-data-mono">{{ $store->store_code }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-headline-lg text-primary">{{ $store->name }}</h1>
                <x-admin.badge :variant="$store->is_active ? 'ready' : 'neutral'" :dot="true">
                    {{ $store->is_active ? 'Active' : 'Inactive' }}
                </x-admin.badge>
                @if ($store->auto_assign_enabled)
                    <x-admin.badge variant="success">Auto-Assign ON</x-admin.badge>
                @endif
            </div>
            <p class="font-data-mono text-body-sm text-outline mt-0.5">{{ $store->store_code }} • {{ $store->area?->name }}, {{ $store->city?->name }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('viewOrdersWorkspace', $store)
                <x-admin.button variant="outline" icon="receipt_long" :href="route('admin.local-stores.orders', $store)">Orders Workspace</x-admin.button>
            @endcan
            @can('managePartners', $store)
                <x-admin.button variant="outline" icon="handshake" :href="route('admin.local-stores.partners', $store)">Manage Partners</x-admin.button>
            @endcan
            @can('manageStaff', $store)
                <x-admin.button variant="outline" icon="badge" :href="route('admin.local-stores.staff', $store)">Manage Staff</x-admin.button>
            @endcan
            @can('update', $store)
                <x-admin.button variant="primary" icon="edit" :href="route('admin.local-stores.edit', $store)">Edit Store</x-admin.button>
            @endcan
            @can('toggleStatus', $store)
                <x-admin.button :variant="$store->is_active ? 'outline' : 'secondary'" wire:click="toggleStatus">
                    {{ $store->is_active ? 'Deactivate' : 'Activate' }}
                </x-admin.button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-8 space-y-6">
            <!-- Overview & Contact -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Contact Person</span>
                    <span class="font-semibold text-primary">{{ $store->contact_person }}</span>
                </div>
                <div>
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Mobile & Email</span>
                    <span class="font-data-mono text-primary block">{{ $store->mobile_number }}</span>
                    @if ($store->email)
                        <span class="text-body-sm text-on-surface-variant">{{ $store->email }}</span>
                    @endif
                </div>
                <div class="sm:col-span-2">
                    <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Store Address</span>
                    <p class="text-body-md text-on-surface">{{ $store->address }} ({{ $store->area?->name }}, {{ $store->city?->name }})</p>
                </div>
            </div>

            <!-- Coverage -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <h2 class="font-title-md text-primary">Service-Area Coverage ({{ $store->serviceAreas->count() }})</h2>
                @if ($store->serviceAreas->count() > 0)
                    <div class="flex flex-wrap gap-2">
                        @foreach ($store->serviceAreas as $sa)
                            <span class="inline-flex items-center gap-1.5 rounded-pill px-3 py-1 bg-surface-subtle border border-border-subtle text-body-sm">
                                <span class="font-data-mono font-bold text-primary">{{ $sa->pincode }}</span>
                                <span class="text-outline">{{ $sa->area?->name }}</span>
                            </span>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state icon="near_me" title="No service areas assigned" description="Edit this store to assign active service areas." />
                @endif
            </div>

            <!-- Linked Delivery Partners -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="font-title-md text-primary">Linked Delivery Partners ({{ $store->activePartnerLinks->count() }})</h2>
                    @can('managePartners', $store)
                        <a href="{{ route('admin.local-stores.partners', $store) }}" class="text-body-sm font-semibold text-secondary hover:underline">Manage Links</a>
                    @endcan
                </div>
                @if ($store->activePartnerLinks->count() > 0)
                    <div class="divide-y divide-border-subtle">
                        @foreach ($store->activePartnerLinks as $link)
                            @php $p = $link->deliveryPartner; @endphp
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div>
                                    <span class="font-semibold text-primary">{{ $p->user->name }}</span>
                                    <span class="font-data-mono text-body-sm text-outline ml-2">{{ $p->partner_code }}</span>
                                    <span class="block text-body-sm text-outline">{{ $p->vehicle_type?->label() }} • {{ $p->vehicle_registration_number }}</span>
                                </div>
                                <x-admin.badge :variant="$p->availability_status?->badgeVariant() ?? 'neutral'">
                                    {{ $p->availability_status?->label() }}
                                </x-admin.badge>
                            </div>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state icon="handshake" title="No partners linked" description="Link active delivery partners to this store for Path B dispatch." />
                @endif
            </div>

            <!-- Authorized Store Staff -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="font-title-md text-primary">Authorized Store Staff ({{ $store->staffProfiles->count() }})</h2>
                    @can('manageStaff', $store)
                        <a href="{{ route('admin.local-stores.staff', $store) }}" class="text-body-sm font-semibold text-secondary hover:underline">Manage Staff</a>
                    @endcan
                </div>
                @if ($store->staffProfiles->count() > 0)
                    <div class="divide-y divide-border-subtle">
                        @foreach ($store->staffProfiles as $profile)
                            <div class="py-2.5 flex items-center justify-between">
                                <div>
                                    <span class="font-semibold text-primary">{{ $profile->user->name }}</span>
                                    <span class="text-body-sm text-outline block">{{ $profile->user->email }} • {{ $profile->designation }}</span>
                                </div>
                                <x-admin.badge :variant="$profile->user->account_status->value === 'active' ? 'ready' : 'neutral'">
                                    {{ ucfirst($profile->user->account_status->value) }}
                                </x-admin.badge>
                            </div>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state icon="badge" title="No store staff assigned" description="Create store manager accounts scoped to this store." />
                @endif
            </div>
        </div>

        <!-- Right Sidebar: Assignment Mode & Activity History -->
        <div class="lg:col-span-4 space-y-6">
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Routing & Partner Mode</h2>
                @can('manageAssignmentSettings', $store)
                    <form wire:submit="saveAssignmentSettings" class="space-y-4">
                        <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                            <span class="font-semibold text-primary">Store Auto-Assignment</span>
                            <input type="checkbox" wire:model="auto_assign_enabled" class="h-4 w-4 rounded border-border-strong text-secondary" />
                        </label>
                        <x-admin.select label="Partner Selection Mode" name="partner_assignment_mode" wire:model="partner_assignment_mode" :options="$modeOptions" />
                        <x-admin.button type="submit" variant="primary" icon="save" class="w-full">Save Settings</x-admin.button>
                    </form>
                @else
                    <div class="space-y-2 text-body-sm">
                        <div class="flex justify-between"><span class="text-outline">Auto-Assign:</span><strong>{{ $store->auto_assign_enabled ? 'Enabled' : 'Disabled' }}</strong></div>
                        <div class="flex justify-between"><span class="text-outline">Partner Mode:</span><strong>{{ $store->partner_assignment_mode?->label() }}</strong></div>
                    </div>
                @endcan
            </div>

            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Activity History</h2>
                @if ($auditLogs->count() > 0)
                    <div class="space-y-2.5 text-body-sm max-h-72 overflow-y-auto">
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
