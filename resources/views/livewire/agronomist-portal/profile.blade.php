<div class="space-y-6">
    <x-admin.page-header
        title="My Agronomist Profile"
        subtitle="{{ $agronomist->agronomist_code }} • {{ $agronomist->qualification }}"
    />

    <x-admin.card title="Profile & Portal Account">
        <div class="space-y-4 text-sm">
            <div class="flex items-center gap-4">
                @php $portalPhotoUrl = $agronomist->photoUrlFor('agronomist.catalogue.media'); @endphp
                <div class="relative flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-full border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] text-[var(--nb-text-secondary)]">
                    @if ($portalPhotoUrl)
                        <img
                            src="{{ $portalPhotoUrl }}"
                            alt="{{ $agronomist->name }}"
                            class="h-full w-full object-cover"
                            onerror="console.warn('Failed to load agronomist photo:', this.src);this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');"
                        />
                        <span class="hidden flex h-full w-full items-center justify-center">
                            <x-admin.lucide name="user-round" class="h-7 w-7" />
                        </span>
                    @else
                        <x-admin.lucide name="user-round" class="h-7 w-7" />
                    @endif
                </div>
                <div>
                    <div class="text-base font-semibold text-[var(--nb-text-primary)]">{{ $agronomist->name }}</div>
                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $agronomist->qualification }}</div>
                    <div class="mt-1 flex flex-wrap gap-2">
                        <x-admin.badge :variant="$agronomist->is_active ? 'success' : 'danger'">
                            {{ $agronomist->is_active ? 'Active Profile' : 'Inactive' }}
                        </x-admin.badge>
                        <x-admin.badge :variant="$agronomist->portal_access_enabled ? 'success' : 'danger'">
                            {{ $agronomist->portal_access_enabled ? 'Portal Access Enabled' : 'Portal Suspended' }}
                        </x-admin.badge>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 border-t border-[var(--nb-border)] pt-4 sm:grid-cols-2">
                <div>
                    <div class="text-xs text-[var(--nb-text-secondary)]">Login Email</div>
                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $agronomist->user?->email }}</div>
                </div>
                <div>
                    <div class="text-xs text-[var(--nb-text-secondary)]">Credentials</div>
                    <div class="text-[var(--nb-text-primary)]">{{ $agronomist->credentials ?: '—' }}</div>
                </div>
            </div>

            @if ($agronomist->short_bio)
                <div class="border-t border-[var(--nb-border)] pt-4">
                    <div class="text-xs text-[var(--nb-text-secondary)]">Biography</div>
                    <div class="mt-1 text-[var(--nb-text-primary)]">{{ $agronomist->short_bio }}</div>
                </div>
            @endif
        </div>
    </x-admin.card>
</div>
