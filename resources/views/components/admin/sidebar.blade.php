@php
    use App\Support\AdminNavigation;

    $user = auth()->user();
    $groups = AdminNavigation::groups();
@endphp

<div>
    <!-- Mobile backdrop -->
    <div
        x-show="mobileMenuOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        @click="mobileMenuOpen = false"
        class="fixed inset-0 z-40 bg-primary-container/35 backdrop-blur-[1px] lg:hidden"
        aria-hidden="true"
    ></div>

    <!-- Sidebar shell -->
    <aside
        :class="[
            mobileMenuOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
            sidebarCollapsed ? 'lg:w-20' : 'lg:w-72'
        ]"
        class="fixed left-0 top-0 z-50 h-screen w-72 bg-surface-container-lowest border-r border-[#dde5df] flex flex-col transition-all duration-200 shadow-[0_1px_8px_rgba(23,59,45,0.06)]"
        aria-label="Admin navigation"
    >
        <!-- Brand Header -->
        <div class="h-16 px-4 flex items-center justify-between border-b border-[#dde5df]/70 shrink-0">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 min-w-0">
                <x-admin.brand-logo size="md" />
                <div class="flex flex-col min-w-0" x-show="!sidebarCollapsed" x-transition.opacity.duration.150ms>
                    <span class="font-title-sm text-primary tracking-tight truncate">Naatibasket</span>
                    <span class="font-label-sm text-secondary uppercase font-semibold tracking-wider">Admin Ops</span>
                </div>
            </a>

            <!-- Desktop collapse button -->
            <button
                type="button"
                @click="toggleSidebar()"
                class="hidden lg:inline-flex items-center justify-center text-outline hover:text-on-surface hover:bg-surface-container-low transition-colors p-1.5 rounded-lg cursor-pointer"
                :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                :title="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            >
                <span class="material-symbols-outlined text-[20px]" x-text="sidebarCollapsed ? 'dock_to_right' : 'dock_to_left'">dock_to_left</span>
            </button>

            <!-- Mobile close button -->
            <button
                type="button"
                @click="mobileMenuOpen = false"
                class="lg:hidden inline-flex items-center justify-center text-outline hover:text-on-surface hover:bg-surface-container-low transition-colors p-1.5 rounded-lg cursor-pointer"
                aria-label="Close navigation menu"
            >
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <!-- Scrollable Navigation Groups -->
        <div class="flex-1 overflow-y-auto scrollbar-thin px-3 py-3 space-y-4">
            @foreach ($groups as $group)
                @php
                    $visibleItems = array_values(array_filter(
                        $group['items'],
                        fn (array $item): bool => AdminNavigation::isVisibleTo($user, $item),
                    ));
                @endphp

                @if ($visibleItems !== [])
                    <div x-data="{ groupOpen: true }" class="space-y-1">
                        <button
                            type="button"
                            @click="if (!sidebarCollapsed) groupOpen = !groupOpen"
                            x-show="!sidebarCollapsed"
                            class="w-full flex items-center justify-between px-2.5 py-1 font-label-sm uppercase tracking-wider text-outline hover:text-on-surface transition-colors cursor-pointer"
                        >
                            <span>{{ $group['group'] }}</span>
                            <span
                                class="material-symbols-outlined text-[15px] transition-transform duration-150"
                                :class="groupOpen ? 'rotate-0' : '-rotate-90'"
                            >
                                expand_more
                            </span>
                        </button>

                        <div x-show="sidebarCollapsed" class="border-t border-[#dde5df]/70 my-1.5"></div>

                        <nav x-show="groupOpen || sidebarCollapsed" class="space-y-0.5">
                            @foreach ($visibleItems as $item)
                                <x-admin.navigation-item
                                    :label="$item['label']"
                                    :icon="$item['icon']"
                                    :route="$item['route']"
                                    :active="AdminNavigation::isActive($item['active_patterns'])"
                                    :badge="$item['badge']"
                                />
                            @endforeach
                        </nav>
                    </div>
                @endif
            @endforeach
        </div>

        <!-- Foundation Status Footer -->
        <div class="p-3 border-t border-[#dde5df]/70 shrink-0">
            <div
                class="px-3 py-2.5 bg-surface-container-low rounded-xl flex items-center justify-between gap-2"
                :class="sidebarCollapsed ? 'justify-center px-2' : ''"
            >
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-2.5 h-2.5 rounded-full bg-secondary shrink-0"></span>
                    <span x-show="!sidebarCollapsed" class="font-label-sm text-on-surface font-semibold truncate">
                        Phase 1 Shell
                    </span>
                </div>
                <span x-show="!sidebarCollapsed" class="font-data-mono text-label-sm text-secondary font-semibold shrink-0">
                    Active
                </span>
            </div>
        </div>
    </aside>
</div>
