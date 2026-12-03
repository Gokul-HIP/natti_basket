<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <a href="{{ route('admin.local-stores.index') }}" class="hover:text-primary transition-colors">Local Stores</a>
                <span>/</span>
                <span class="font-semibold text-primary">{{ $storeId ? $store_code : 'Add Local Store' }}</span>
            </nav>
            <h1 class="font-headline-lg text-primary">{{ $storeId ? 'Edit Local Store' : 'Add Local Store' }}</h1>
        </div>
        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.local-stores.index')">Back to Stores</x-admin.button>
    </div>

    <form wire:submit="save" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-8 space-y-6">
            <!-- Store Details -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Store Profile & Location</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-admin.input label="Store Name" name="name" wire:model="name" placeholder="e.g. Jayanagar Fresh Hub" required />
                    <x-admin.input label="Contact Person / Manager" name="contact_person" wire:model="contact_person" placeholder="e.g. Suresh Gowda" required />
                    <x-admin.input label="Mobile Number" name="mobile_number" wire:model="mobile_number" placeholder="e.g. 9876543210" required />
                    <x-admin.input label="Email" name="email" type="email" wire:model="email" placeholder="store@naatibasket.com" />
                    <x-admin.select label="City" name="city_id" wire:model.live="city_id" :options="$cityOptions" placeholder="Select active city..." required />
                    <x-admin.select label="Area" name="area_id" wire:model="area_id" :options="$areaOptions" placeholder="Select active area..." required />
                </div>

                <div class="space-y-1.5">
                    <label for="store_address" class="block font-label-md text-on-surface font-semibold">Full Address</label>
                    <textarea
                        id="store_address"
                        wire:model="address"
                        rows="3"
                        required
                        class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    ></textarea>
                    @error('address') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Service-Area Coverage -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <div class="border-b border-border-subtle pb-3">
                    <h2 class="font-title-md text-primary">Supported Service Areas</h2>
                    <p class="text-body-sm text-on-surface-variant">Only active serviceable pincodes (active city, area, and service area) are selectable.</p>
                </div>

                @error('selectedServiceAreaIds') <x-admin.alert type="danger">{{ $message }}</x-admin.alert> @enderror
                @error('service_area_ids') <x-admin.alert type="danger">{{ $message }}</x-admin.alert> @enderror

                @if ($availableServiceAreas->count() > 0)
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5 max-h-64 overflow-y-auto p-1">
                        @foreach ($availableServiceAreas as $sa)
                            <label class="flex items-start gap-2.5 p-2.5 rounded-control border border-border-subtle bg-surface-subtle hover:border-secondary cursor-pointer">
                                <input type="checkbox" value="{{ $sa->id }}" wire:model="selectedServiceAreaIds" class="mt-0.5 h-4 w-4 rounded border-border-strong text-secondary" />
                                <div class="text-body-sm">
                                    <span class="font-data-mono font-bold text-primary block">{{ $sa->pincode }}</span>
                                    <span class="text-outline">{{ $sa->area?->name }}, {{ $sa->area?->city?->name }}</span>
                                </div>
                            </label>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state icon="near_me" title="No active service areas" description="Create and activate service areas in Phase 4 Service Area Management first." />
                @endif
            </div>

            @if (! $storeId)
                <!-- Optional Initial Store Staff Account -->
                <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                    <label class="flex items-center justify-between cursor-pointer">
                        <div>
                            <h2 class="font-title-md text-primary">Store Staff Account Setup (Optional)</h2>
                            <p class="text-body-sm text-on-surface-variant">Create an initial Local Store Manager account scoped to this store.</p>
                        </div>
                        <input type="checkbox" wire:model.live="createInitialStaff" class="h-4 w-4 rounded border-border-strong text-secondary" />
                    </label>

                    @if ($createInitialStaff)
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-border-subtle">
                            <x-admin.input label="Staff Full Name" name="staff_name" wire:model="staff_name" required />
                            <x-admin.input label="Staff Email" name="staff_email" type="email" wire:model="staff_email" required />
                            <x-admin.input label="Staff Mobile" name="staff_mobile" wire:model="staff_mobile" />
                            <x-admin.input label="Initial Password" name="staff_password" type="password" wire:model="staff_password" required />
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <!-- Right Column: Routing & Status -->
        <div class="lg:col-span-4 space-y-6">
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Assignment Configuration</h2>

                @if (! $storeId)
                    <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                        <div>
                            <span class="font-semibold text-primary block">Store Operating Status</span>
                            <span class="text-body-sm text-outline">Active & eligible for routing</span>
                        </div>
                        <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-secondary" />
                    </label>
                @endif

                <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                    <div>
                        <span class="font-semibold text-primary block">Store Auto-Assignment</span>
                        <span class="text-body-sm text-outline">Allow automatic order routing to this store</span>
                    </div>
                    <input type="checkbox" wire:model="auto_assign_enabled" class="h-4 w-4 rounded border-border-strong text-secondary" />
                </label>

                <x-admin.select
                    label="Partner Assignment Mode"
                    name="partner_assignment_mode"
                    wire:model="partner_assignment_mode"
                    :options="$modeOptions"
                    required
                />
            </div>

            <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col gap-2.5">
                <x-admin.button type="submit" variant="primary" icon="save" class="w-full">
                    {{ $storeId ? 'Update Local Store' : 'Create Local Store' }}
                </x-admin.button>
                <x-admin.button variant="outline" :href="route('admin.local-stores.index')" class="w-full">Cancel</x-admin.button>
            </div>
        </div>
    </form>
</div>
