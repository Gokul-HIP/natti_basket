@props([
    'pageTitle' => 'Dashboard',
    'breadcrumbs' => [],
])

@php
    $user = auth()->user();
@endphp

<header
    :class="sidebarCollapsed ? 'lg:left-20' : 'lg:left-72'"
    class="fixed top-0 left-0 right-0 z-40 h-16 bg-surface-container-lowest border-b border-[#dde5df] px-4 sm:px-6 flex items-center justify-between gap-3 transition-all duration-200 shadow-[0_1px_8px_rgba(23,59,45,0.04)]"
>
    <!-- Left: Mobile Toggle, Breadcrumb & Page Title, Search Placeholder -->
    <div class="flex items-center gap-3 sm:gap-5 flex-1 min-w-0">
        <button
            type="button"
            @click="mobileMenuOpen = !mobileMenuOpen"
            class="lg:hidden inline-flex items-center justify-center p-2 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-container-low transition-colors cursor-pointer"
            aria-label="Open navigation menu"
        >
            <span class="material-symbols-outlined text-[22px]">menu</span>
        </button>

        <div class="min-w-0">
            <div class="hidden xl:block">
                <x-admin.breadcrumb :items="$breadcrumbs !== [] ? $breadcrumbs : [['label' => $pageTitle]]" />
            </div>
            <div class="xl:hidden font-title-sm text-primary truncate">
                {{ $pageTitle }}
            </div>
        </div>

        <!-- Global Search Interface Placeholder -->
        <div class="hidden md:block relative w-full max-w-sm lg:max-w-md ml-auto xl:ml-4">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[18px] pointer-events-none">search</span>
            <input
                type="search"
                aria-label="Global operations search placeholder"
                placeholder="Search Order ID, Mobile, or Batch (Phase 2)..."
                @keydown.enter.prevent="$dispatch('naati-toast', { type: 'info', title: 'Global Search Placeholder', message: 'Global search will query live orders, customers, and SKUs in Phase 2.' })"
                class="w-full pl-9 pr-14 py-1.5 rounded-lg border border-[#dde5df] bg-surface font-body-md text-on-surface placeholder:text-outline focus:border-secondary focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-secondary/15"
            />
            <span class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded border border-[#dde5df] bg-surface-container-lowest px-1.5 py-0.5 font-data-mono text-[10px] text-outline">
                Soon
            </span>
        </div>
    </div>

    <!-- Right: Quick Action, Notification Bell, Profile Dropdown -->
    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
        <!-- Quick Action Placeholder -->
        <x-admin.button
            variant="primary"
            size="sm"
            icon="add"
            class="hidden sm:inline-flex"
            @click="$dispatch('open-modal', 'quick-action-placeholder')"
        >
            Create Order
        </x-admin.button>

        <!-- Notification Bell Placeholder -->
        <x-admin.dropdown width="w-80" align="right">
            <x-slot:trigger>
                <button
                    type="button"
                    class="relative p-2 rounded-lg text-outline hover:text-on-surface hover:bg-surface-container-low transition-colors cursor-pointer"
                    aria-label="Notifications"
                >
                    <span class="material-symbols-outlined text-[22px]">notifications</span>
                    <span class="absolute top-1 right-1 min-w-4 h-4 px-1 bg-surface-container-high text-primary rounded-full flex items-center justify-center font-data-mono text-[10px] font-bold border border-[#dde5df]">
                        0
                    </span>
                </button>
            </x-slot:trigger>

            <div class="px-4 py-2.5 border-b border-[#dde5df] flex items-center justify-between">
                <span class="font-title-sm text-body-md text-primary">Notifications</span>
                <x-admin.badge variant="neutral">Phase 1 Placeholder</x-admin.badge>
            </div>
            <div class="px-4 py-5 text-center space-y-1.5">
                <span class="material-symbols-outlined text-[26px] text-secondary">notifications_paused</span>
                <p class="font-body-sm text-on-surface font-medium">No unread operational alerts</p>
                <p class="font-body-sm text-outline">
                    Live order, dispatch, and low-stock notifications will appear here once modules are connected.
                </p>
            </div>
        </x-admin.dropdown>

        <!-- Admin Profile Dropdown -->
        <x-admin.dropdown width="w-64" align="right">
            <x-slot:trigger>
                <button
                    type="button"
                    class="flex items-center gap-2.5 pl-2 pr-1.5 py-1 rounded-xl hover:bg-surface-container-low transition-colors cursor-pointer"
                    aria-label="Account menu"
                >
                    <div class="w-8 h-8 rounded-full bg-primary-container text-on-primary flex items-center justify-center font-title-sm text-body-sm font-bold shrink-0">
                        {{ $user?->initials() ?? 'NB' }}
                    </div>
                    <div class="hidden sm:flex flex-col text-left max-w-[140px]">
                        <span class="font-title-sm text-body-md font-semibold text-on-surface leading-tight truncate">
                            {{ $user?->name ?? 'Operations Staff' }}
                        </span>
                        <span class="font-label-sm text-secondary font-medium leading-none truncate mt-0.5">
                            {{ $user?->primaryRoleLabel() ?? 'Operations Staff' }}
                        </span>
                    </div>
                    <span class="material-symbols-outlined text-outline text-[18px]">expand_more</span>
                </button>
            </x-slot:trigger>

            <div class="px-4 py-2.5 border-b border-[#dde5df]">
                <p class="font-title-sm text-body-md text-primary truncate">{{ $user?->name }}</p>
                <p class="font-body-sm text-outline truncate">{{ $user?->email }}</p>
                <div class="mt-1.5">
                    <x-admin.badge variant="new">{{ $user?->primaryRoleLabel() ?? 'Operations Staff' }}</x-admin.badge>
                </div>
            </div>

            <div class="py-1">
                <a
                    href="{{ route('admin.dashboard') }}"
                    class="flex items-center gap-2.5 px-4 py-2 text-body-md text-on-surface hover:bg-surface-container-low transition-colors"
                >
                    <span class="material-symbols-outlined text-[18px] text-secondary">dashboard</span>
                    <span>Operations Dashboard</span>
                </a>
                <button
                    type="button"
                    @click="$dispatch('naati-toast', { type: 'info', title: 'Profile & Security', message: 'Staff profile management will be connected in the Staff & Roles phase.' })"
                    class="w-full flex items-center gap-2.5 px-4 py-2 text-body-md text-on-surface-variant hover:bg-surface-container-low transition-colors text-left cursor-pointer"
                >
                    <span class="material-symbols-outlined text-[18px] text-outline">manage_accounts</span>
                    <span>Profile Preferences (Soon)</span>
                </button>
            </div>

            <div class="border-t border-[#dde5df] pt-1">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-body-md font-semibold text-error hover:bg-error-container/40 transition-colors text-left cursor-pointer"
                    >
                        <span class="material-symbols-outlined text-[18px]">logout</span>
                        <span>Sign Out</span>
                    </button>
                </form>
            </div>
        </x-admin.dropdown>
    </div>
</header>
