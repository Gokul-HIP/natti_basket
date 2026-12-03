<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <a href="{{ route('admin.delivery-partners.index') }}" class="hover:text-primary transition-colors">Delivery Partners</a>
                <span>/</span>
                <span class="font-semibold text-primary">{{ $partnerId ? $partner_code : 'Add Partner' }}</span>
            </nav>
            <h1 class="font-headline-lg text-primary">{{ $partnerId ? 'Edit Delivery Partner' : 'Add Delivery Partner' }}</h1>
        </div>
        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.delivery-partners.index')">Back to Partners</x-admin.button>
    </div>

    <form wire:submit="save" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-8 space-y-6">
            <!-- Personal & Account Details (Canonical User) -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Partner Account & Contact Details</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-admin.input label="Full Name" name="name" wire:model="name" required />
                    <x-admin.input label="Mobile Number" name="mobile_number" wire:model="mobile_number" required />
                    <x-admin.input label="Email Address" name="email" type="email" wire:model="email" required />
                    @if (! $partnerId)
                        <x-admin.input label="Account Password" name="password" type="password" wire:model="password" required />
                    @else
                        <x-admin.input label="Joining Date" name="joining_date" type="date" wire:model="joining_date" />
                    @endif
                </div>

                <div class="space-y-1.5">
                    <label for="partner_address" class="block font-label-md text-on-surface font-semibold">Address</label>
                    <textarea id="partner_address" wire:model="address" rows="2" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"></textarea>
                </div>

                <!-- Profile Photo -->
                <div class="space-y-2 pt-2">
                    <label class="block font-label-md text-on-surface font-semibold">Profile Photo (JPEG, PNG, WebP — max 2 MB)</label>
                    <div class="flex flex-wrap items-center gap-4 p-3 rounded-control border border-border-subtle bg-surface-subtle">
                        @if ($photoUpload && method_exists($photoUpload, 'isPreviewable') && $photoUpload->isPreviewable())
                            <div class="relative">
                                <img src="{{ $photoUpload->temporaryUrl() }}" alt="Preview" class="h-16 w-16 rounded-full object-cover border border-secondary" />
                                <button type="button" wire:click="clearUploadedPhoto" class="absolute -top-1 -right-1 h-5 w-5 rounded-full bg-danger text-on-error text-xs cursor-pointer">×</button>
                            </div>
                        @elseif ($existingPhotoPath && ! $removeExistingPhoto)
                            <div class="relative">
                                <img src="{{ $media->urlFor($existingPhotoPath) }}" alt="Current Photo" class="h-16 w-16 rounded-full object-cover border border-border-strong" />
                                <button type="button" wire:click="markRemoveExistingPhoto" class="absolute -top-1 -right-1 h-5 w-5 rounded-full bg-danger text-on-error text-xs cursor-pointer">×</button>
                            </div>
                        @else
                            <div class="h-16 w-16 rounded-full bg-card border border-dashed border-border-strong flex items-center justify-center text-outline">
                                <span class="material-symbols-outlined text-[24px]">person</span>
                            </div>
                        @endif
                        <div class="flex-1 min-w-[200px]">
                            <input type="file" wire:model="photoUpload" accept="image/jpeg,image/png,image/webp" class="block w-full text-body-sm text-on-surface-variant file:mr-3 file:py-1.5 file:px-3 file:rounded-control file:border file:border-btn-outline-border file:bg-card file:text-primary file:font-semibold cursor-pointer" />
                            @error('photoUpload') <p class="text-body-sm text-danger mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <!-- Vehicle Details -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Vehicle Details</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <x-admin.select label="Vehicle Type" name="vehicle_type" wire:model="vehicle_type" :options="$vehicleOptions" required />
                    <x-admin.input label="Registration Number" name="vehicle_registration_number" wire:model="vehicle_registration_number" placeholder="e.g. KA-01-AB-1234" required />
                    @if (! $partnerId)
                        <x-admin.input label="Joining Date" name="joining_date" type="date" wire:model="joining_date" />
                    @endif
                </div>
            </div>

            <!-- Service-Area Coverage -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <div class="border-b border-border-subtle pb-3">
                    <h2 class="font-title-md text-primary">Assigned Service Areas</h2>
                    <p class="text-body-sm text-on-surface-variant">Select active serviceable pincodes covered by this delivery partner.</p>
                </div>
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
                    <x-admin.empty-state icon="near_me" title="No active service areas" description="Create and activate service areas first." />
                @endif
            </div>
        </div>

        <!-- Right Sidebar -->
        <div class="lg:col-span-4 space-y-6">
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Operations & Assignment</h2>

                @if (! $partnerId)
                    <x-admin.select label="Link Local Store (Optional)" name="initial_store_id" wire:model="initial_store_id" :options="$storeOptions" placeholder="Independent (No Store)" />
                    <x-admin.select label="Initial Availability" name="availability_status" wire:model="availability_status" :options="$availabilityOptions" required />
                    <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                        <span class="font-semibold text-primary">Profile Active</span>
                        <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-secondary" />
                    </label>
                @endif

                <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                    <div>
                        <span class="font-semibold text-primary block">Independent Auto-Assign</span>
                        <span class="text-body-sm text-outline">Eligible when unlinked from any store</span>
                    </div>
                    <input type="checkbox" wire:model="auto_assign_enabled" class="h-4 w-4 rounded border-border-strong text-secondary" />
                </label>
            </div>

            <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col gap-2.5">
                <x-admin.button type="submit" variant="primary" icon="save" class="w-full">
                    {{ $partnerId ? 'Update Partner' : 'Save Delivery Partner' }}
                </x-admin.button>
                <x-admin.button variant="outline" :href="route('admin.delivery-partners.index')" class="w-full">Cancel</x-admin.button>
            </div>
        </div>
    </form>
</div>
