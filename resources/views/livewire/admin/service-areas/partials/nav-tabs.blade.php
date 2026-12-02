<div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-2 shadow-botanical flex flex-wrap items-center gap-1.5">
    @can('service-areas.view')
        <a
            href="{{ route('admin.service-areas.index') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-body-sm font-semibold transition-colors {{ request()->routeIs('admin.service-areas.index') ? 'bg-primary-container text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' }}"
        >
            <span class="material-symbols-outlined text-[17px]">near_me</span>
            <span>Service Areas (Pincodes)</span>
        </a>

        <a
            href="{{ route('admin.service-areas.cities') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-body-sm font-semibold transition-colors {{ request()->routeIs('admin.service-areas.cities') ? 'bg-primary-container text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' }}"
        >
            <span class="material-symbols-outlined text-[17px]">location_city</span>
            <span>Cities</span>
        </a>

        <a
            href="{{ route('admin.service-areas.areas') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-body-sm font-semibold transition-colors {{ request()->routeIs('admin.service-areas.areas') ? 'bg-primary-container text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' }}"
        >
            <span class="material-symbols-outlined text-[17px]">map</span>
            <span>Areas</span>
        </a>
    @endcan

    @can('service-areas.test-pincode')
        <a
            href="{{ route('admin.service-areas.pincode-test') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-body-sm font-semibold transition-colors {{ request()->routeIs('admin.service-areas.pincode-test') ? 'bg-primary-container text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' }}"
        >
            <span class="material-symbols-outlined text-[17px]">pin_drop</span>
            <span>Pincode Test Tool</span>
        </a>
    @endcan
</div>
