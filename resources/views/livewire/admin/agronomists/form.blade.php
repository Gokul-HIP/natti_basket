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
                @php
                    $hasTempPhoto = $photoUpload instanceof \Illuminate\Http\UploadedFile;
                    $hasSavedPhoto = $existingPhotoPath && ! $removeExistingPhoto;
                @endphp
                <div class="space-y-4">
                    <div class="flex items-center gap-4">
                        <div class="relative h-24 w-24 shrink-0 overflow-hidden rounded-full border-2 border-[var(--nb-border)] bg-[var(--nb-surface-muted)] flex items-center justify-center shadow-xs">
                            @if ($hasTempPhoto)
                                <img src="{{ $photoUpload->temporaryUrl() }}" alt="New photo preview" class="h-full w-full object-cover" />
                            @elseif ($hasSavedPhoto)
                                <img
                                    src="{{ route('admin.catalogue.media', ['path' => $existingPhotoPath], false) }}"
                                    alt="{{ $name ?: 'Agronomist photo' }}"
                                    class="h-full w-full object-cover"
                                    onerror="console.warn('Failed to load agronomist photo:', this.src);this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');"
                                />
                                <span class="hidden flex h-full w-full items-center justify-center">
                                    <x-admin.lucide name="user-round" class="h-10 w-10 text-[var(--nb-text-secondary)]" />
                                </span>
                            @else
                                <x-admin.lucide name="user-round" class="h-10 w-10 text-[var(--nb-text-secondary)]" />
                            @endif
                        </div>

                        <div class="min-w-0 space-y-1 text-xs">
                            @if ($hasTempPhoto)
                                <x-admin.badge variant="info">New Selection</x-admin.badge>
                                <p class="truncate text-[var(--nb-text-secondary)]">{{ $photoUpload->getClientOriginalName() }}</p>
                            @elseif ($hasSavedPhoto)
                                <x-admin.badge variant="success">Saved Photo</x-admin.badge>
                                <p class="text-[var(--nb-text-secondary)]">Visible on verified products.</p>
                            @elseif ($existingPhotoPath && $removeExistingPhoto)
                                <x-admin.badge variant="warning">Pending Removal</x-admin.badge>
                                <p class="text-[var(--nb-text-secondary)]">Will be removed on save.</p>
                            @else
                                <span class="font-medium text-[var(--nb-text-primary)]">No photo uploaded</span>
                                <p class="text-[var(--nb-text-secondary)]">JPEG, PNG, or WebP up to 2 MB.</p>
                            @endif
                        </div>
                    </div>

                    <label
                        for="agronomist-photo-input"
                        class="flex items-center justify-center gap-2 rounded-xl border-2 border-dashed border-[var(--nb-border)] bg-[var(--nb-surface-muted)]/60 px-4 py-3 text-xs font-semibold text-[var(--nb-text-primary)] hover:border-[var(--nb-brand-secondary)] hover:bg-[var(--nb-surface-muted)] transition-colors cursor-pointer"
                    >
                        <x-admin.lucide name="upload" class="h-4 w-4 text-[var(--nb-brand-secondary)]" />
                        <span>{{ ($hasTempPhoto || $hasSavedPhoto) ? 'Replace Profile Photo' : 'Upload Profile Photo' }}</span>
                        <input
                            id="agronomist-photo-input"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            wire:model="photoUpload"
                            class="sr-only"
                        />
                    </label>

                    <div wire:loading wire:target="photoUpload" class="text-xs font-medium text-[var(--nb-brand-secondary)]">
                        Preparing photo preview...
                    </div>

                    @error('photoUpload') <p class="text-xs text-danger">{{ $message }}</p> @enderror

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($hasTempPhoto || $hasSavedPhoto)
                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="removePhoto">
                                <span class="inline-flex items-center gap-1.5">
                                    <x-admin.lucide name="trash-2" class="h-3.5 w-3.5 text-danger" />
                                    <span>{{ $hasTempPhoto ? 'Clear Selection' : 'Remove Photo' }}</span>
                                </span>
                            </x-admin.button>
                        @elseif ($existingPhotoPath && $removeExistingPhoto)
                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="restoreExistingPhoto">
                                <span class="inline-flex items-center gap-1.5">
                                    <x-admin.lucide name="refresh-cw" class="h-3.5 w-3.5" />
                                    <span>Keep Existing Photo</span>
                                </span>
                            </x-admin.button>
                        @endif
                    </div>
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
