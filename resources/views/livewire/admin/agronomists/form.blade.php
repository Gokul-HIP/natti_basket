<div class="space-y-6">
    <x-admin.page-header
        title="{{ $agronomistId ? 'Edit Agronomist' : 'Add Agronomist' }}"
        subtitle="Maintain qualified agronomist profile information and approval credentials."
    >
        <x-admin.button href="{{ route('admin.agronomists.index') }}" variant="secondary" size="sm">Back to Agronomists</x-admin.button>
    </x-admin.page-header>

    <form wire:submit="save" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="Agronomist Profile">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-admin.input
                        label="Full Name"
                        name="name"
                        wire:model="name"
                        placeholder="e.g. Dr. Kavitha Rao"
                        required
                    />
                    <x-admin.input
                        label="Qualification / Degree"
                        name="qualification"
                        wire:model="qualification"
                        placeholder="e.g. Ph.D. in Agronomy (UAS Bangalore)"
                        required
                    />
                    <div class="sm:col-span-2">
                        <x-admin.input
                            label="Credentials / Registrations"
                            name="credentials"
                            wire:model="credentials"
                            placeholder="e.g. ICAR Certified Soil & Organic Produce Specialist"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Short Biography</label>
                        <textarea
                            wire:model="short_bio"
                            rows="4"
                            placeholder="Brief summary of agricultural expertise displayed on verified products..."
                            class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                        ></textarea>
                        @error('short_bio') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Profile Photo">
                <div class="space-y-3">
                    @if ($photoUpload)
                        <img src="{{ $photoUpload->temporaryUrl() }}" alt="Preview" class="h-24 w-24 rounded-full border border-[var(--nb-border)] object-cover" />
                    @elseif ($existingPhotoPath && ! $removeExistingPhoto)
                        <img src="{{ route('admin.catalogue.media', ['path' => $existingPhotoPath]) }}" alt="{{ $name }}" class="h-24 w-24 rounded-full border border-[var(--nb-border)] object-cover" />
                    @endif

                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        wire:model="photoUpload"
                        class="block w-full text-xs text-[var(--nb-text-secondary)]"
                    />
                    @error('photoUpload') <p class="text-xs text-danger">{{ $message }}</p> @enderror

                    @if (($existingPhotoPath && ! $removeExistingPhoto) || $photoUpload)
                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="removePhoto">
                            Remove Photo
                        </x-admin.button>
                    @endif
                </div>
            </x-admin.card>

            <x-admin.card title="Status">
                <label class="flex items-center justify-between rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 cursor-pointer">
                    <div>
                        <span class="block text-sm font-semibold text-[var(--nb-text-primary)]">Active Agronomist</span>
                        <span class="text-xs text-[var(--nb-text-secondary)]">Eligible to approve product verifications</span>
                    </div>
                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-[var(--nb-border)] text-[var(--nb-brand-secondary)]" />
                </label>

                <div class="mt-4 flex justify-end">
                    <x-admin.button type="submit" variant="primary">
                        {{ $agronomistId ? 'Update Agronomist' : 'Save Agronomist' }}
                    </x-admin.button>
                </div>
            </x-admin.card>
        </div>
    </form>
</div>
