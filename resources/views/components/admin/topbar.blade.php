@props([
    'pageTitle' => 'Dashboard',
    'breadcrumbs' => [],
])

@php
    $user = auth()->user();
    $isPartnerSearch = $user !== null
        && ! $user->can('orders.view')
        && $user->deliveryPartnerProfile !== null
        && ($user->hasRole(\App\Enums\AdminRole::DeliveryPartner->value) || $user->can('delivery-partners.workspace'));
    $searchPlaceholder = $isPartnerSearch ? 'Search my deliveries…' : 'Search orders, customers, products…';
    $searchEndpoint = route('admin.search', [], false);
@endphp

<header
    :class="sidebarCollapsed ? 'lg:left-20' : 'lg:left-72'"
    class="fixed top-0 left-0 right-0 z-40 h-16 bg-header border-b border-header-border px-4 sm:px-6 flex items-center justify-between gap-3 transition-all duration-200 shadow-topbar"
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

        <!-- Global Operations Search -->
        <div
            class="hidden md:block relative w-full max-w-sm lg:max-w-md ml-auto xl:ml-4"
            x-data="{
                q: '',
                open: false,
                loading: false,
                groups: [],
                activeIndex: -1,
                abortCtrl: null,
                debounceTimer: null,
                flatItems() {
                    const out = [];
                    this.groups.forEach((g) => (g.items || []).forEach((it) => out.push(it)));
                    return out;
                },
                onInput() {
                    if (this.debounceTimer) clearTimeout(this.debounceTimer);
                    const term = this.q.trim();
                    if (term.length < 2) {
                        if (this.abortCtrl) this.abortCtrl.abort();
                        this.groups = [];
                        this.activeIndex = -1;
                        this.loading = false;
                        this.open = false;
                        return;
                    }
                    this.open = true;
                    this.loading = true;
                    this.debounceTimer = setTimeout(() => this.fetchResults(term), 200);
                },
                async fetchResults(term) {
                    if (this.abortCtrl) this.abortCtrl.abort();
                    this.abortCtrl = new AbortController();
                    try {
                        const res = await fetch(@js($searchEndpoint) + '?q=' + encodeURIComponent(term), {
                            headers: { 'Accept': 'application/json' },
                            signal: this.abortCtrl.signal,
                        });
                        if (!res.ok) throw new Error('Search failed');
                        const data = await res.json();
                        this.groups = Array.isArray(data.groups) ? data.groups : [];
                        this.activeIndex = -1;
                    } catch (e) {
                        if (e && e.name === 'AbortError') return;
                        this.groups = [];
                    } finally {
                        this.loading = false;
                    }
                },
                move(delta) {
                    const items = this.flatItems();
                    if (!items.length) return;
                    this.open = true;
                    this.activeIndex = (this.activeIndex + delta + items.length) % items.length;
                },
                go() {
                    const items = this.flatItems();
                    if (this.activeIndex >= 0 && items[this.activeIndex]) {
                        window.location.href = items[this.activeIndex].url;
                    }
                },
                clearAndClose() {
                    this.q = '';
                    this.groups = [];
                    this.open = false;
                    this.activeIndex = -1;
                    if (this.abortCtrl) this.abortCtrl.abort();
                },
                activeId() {
                    const items = this.flatItems();
                    return (this.activeIndex >= 0 && items[this.activeIndex]) ? ('topbar-opt-' + items[this.activeIndex].id) : null;
                }
            }"
            @click.outside="open = false"
            @keydown.window="
                const tag = ($event.target.tagName || '').toLowerCase();
                const inField = tag === 'input' || tag === 'textarea' || tag === 'select' || $event.target.isContentEditable;
                if (($event.key === 'k' || $event.key === 'K') && ($event.metaKey || $event.ctrlKey)) {
                    $event.preventDefault();
                    $refs.searchInput.focus();
                } else if ($event.key === '/' && !inField && !$event.metaKey && !$event.ctrlKey && !$event.altKey) {
                    $event.preventDefault();
                    $refs.searchInput.focus();
                }
            "
        >
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[18px] pointer-events-none" aria-hidden="true">search</span>
            <input
                x-ref="searchInput"
                type="search"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="admin-topbar-search-listbox"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-activedescendant="activeId()"
                aria-label="{{ $searchPlaceholder }}"
                placeholder="{{ $searchPlaceholder }}"
                maxlength="80"
                autocomplete="off"
                x-model="q"
                @input="onInput()"
                @focus="if (q.trim().length >= 2) open = true"
                @keydown.arrow-down.prevent="move(1)"
                @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="go()"
                @keydown.escape.prevent="clearAndClose()"
                class="w-full pl-9 pr-10 py-1.5 rounded-control border border-input-border bg-dashboard font-body-md text-input-text placeholder:text-input-placeholder focus:border-input-focus focus:bg-input-bg focus:outline-none focus:ring-2 focus:ring-input-focus/15"
            />
            <kbd class="hidden lg:inline-block absolute right-2.5 top-1/2 -translate-y-1/2 rounded border border-border-subtle bg-card px-1.5 py-0.5 font-data-mono text-[10px] text-text-muted pointer-events-none">/</kbd>

            <div
                id="admin-topbar-search-listbox"
                role="listbox"
                x-show="open"
                x-cloak
                class="absolute left-0 right-0 mt-1.5 min-w-[360px] max-h-96 overflow-y-auto rounded-xl border border-border-subtle bg-card shadow-dropdown z-50 p-2 space-y-2"
                aria-live="polite"
            >
                <template x-if="loading">
                    <p class="px-3 py-2 text-xs text-outline">Searching…</p>
                </template>
                <template x-if="!loading && groups.length === 0">
                    <p class="px-3 py-2 text-xs text-outline">No results for “<span x-text="q.trim()"></span>”</p>
                </template>
                <template x-for="(group, gIdx) in groups" :key="group.key">
                    <div>
                        <p class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-outline" x-text="group.label"></p>
                        <ul class="space-y-0.5">
                            <template x-for="item in group.items" :key="item.id">
                                <li>
                                    <a
                                        :id="'topbar-opt-' + item.id"
                                        role="option"
                                        :aria-selected="activeId() === ('topbar-opt-' + item.id) ? 'true' : 'false'"
                                        :href="item.url"
                                        :class="activeId() === ('topbar-opt-' + item.id) ? 'bg-surface-container-low text-primary' : 'hover:bg-surface-container-low'"
                                        class="flex items-center gap-2.5 px-2.5 py-2 rounded-lg transition-colors"
                                    >
                                        <template x-if="item.thumb">
                                            <img :src="item.thumb" alt="" class="w-8 h-8 rounded object-cover border border-border-subtle shrink-0" />
                                        </template>
                                        <template x-if="!item.thumb">
                                            <span class="w-8 h-8 rounded bg-surface-container flex items-center justify-center text-secondary shrink-0">
                                                <span class="material-symbols-outlined text-[16px]" x-text="item.icon"></span>
                                            </span>
                                        </template>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-semibold text-primary truncate" x-text="item.title"></span>
                                            <span class="block text-xs text-outline truncate" x-text="item.subtitle"></span>
                                        </span>
                                    </a>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Right: Quick Action, Notification Bell, Profile Dropdown -->
    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
        <!-- Quick Action Placeholder -->
        @can('orders.create')
            <x-admin.button
                variant="primary"
                size="sm"
                icon="add"
                class="hidden sm:inline-flex"
                @click="$dispatch('open-modal', 'quick-action-placeholder')"
            >
                Create Order
            </x-admin.button>
        @endcan

        <livewire:admin.notifications.bell />

        <!-- Admin Profile Dropdown -->
        <x-admin.dropdown width="w-64" align="right">
            <x-slot:trigger>
                <button
                    type="button"
                    class="flex items-center gap-2.5 pl-2 pr-1.5 py-1 rounded-xl hover:bg-surface-container-low transition-colors cursor-pointer"
                    aria-label="Account menu"
                >
                    <x-admin.avatar :user="$user" size="sm" />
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

            <div class="px-4 py-2.5 border-b border-border-subtle">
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
                <a
                    href="{{ route('admin.profile') }}"
                    wire:navigate
                    class="flex items-center gap-2.5 px-4 py-2 text-body-md text-on-surface hover:bg-surface-container-low transition-colors"
                >
                    <span class="material-symbols-outlined text-[18px] text-secondary">manage_accounts</span>
                    <span>My Profile &amp; Security</span>
                </a>
            </div>

            <div class="border-t border-border-subtle pt-1">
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
