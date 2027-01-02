@php
    $classifyType = static function (?string $type): string {
        $value = strtolower((string) $type);
        if (str_contains($value, 'payment')) {
            return 'payment';
        }
        if (str_contains($value, 'refund') || str_contains($value, 'low_stock') || str_contains($value, 'stock')) {
            return 'amber';
        }
        if (str_contains($value, 'delivery')) {
            return 'delivery';
        }
        if (str_contains($value, 'order')) {
            return 'order';
        }

        return 'neutral';
    };

    $formatMessageHtml = static function (string $text): string {
        $escaped = e($text);

        return preg_replace(
            '/\b(NB-[A-Z]+-\d+|#[A-Z0-9-]+)\b/',
            '<strong class="font-semibold text-[var(--nb-text-primary)]">$1</strong>',
            $escaped
        ) ?? $escaped;
    };
@endphp

<div
    class="relative inline-flex items-center"
    @if ($canView && $userId)
        wire:poll.30s="refreshBell"
        data-testid="admin-bell-root"
        data-poll-seconds="{{ (int) $pollSeconds }}"
        data-fallback-poll-seconds="{{ (int) $fallbackPollSeconds }}"
        x-data="{
            ...naatiNotificationRealtime({
                userId: {{ (int) $userId }},
                soundEnabled: @js($soundEnabled),
                knownIds: @js($knownIds),
                initialUnread: {{ (int) $unreadCount }},
                pollSeconds: {{ (int) $pollSeconds }},
                fallbackPollSeconds: {{ (int) $fallbackPollSeconds }},
            }),
            ...naatiNotificationBellUI({
                userId: {{ (int) $userId }},
            }),
            bootAll() {
                this.boot();
                this.initBellUI();
            }
        }"
        x-init="bootAll()"
        @admin-notifications-sound-updated.window="soundEnabled = $event.detail.enabled"
        @click.window="if (open && $event.target && $event.target.isConnected && !$event.composedPath().includes($el)) closeDropdown(false)"
        @keydown.escape.window="onEscape()"
    @endif
>
    @if ($canView)
        <button
            type="button"
            x-ref="bellButton"
            @click="toggleDropdown()"
            :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="true"
            aria-label="Notifications, {{ (int) $unreadCount }} unread"
            data-testid="admin-notifications-bell"
            class="nb-bell-trigger relative p-2 rounded-lg text-[var(--nb-text-secondary)] hover:text-[var(--nb-text-primary)] hover:bg-[var(--nb-surface-muted)] transition-colors cursor-pointer"
        >
            <span
                class="material-symbols-outlined text-[22px] block"
                :class="{ 'nb-bell-ring': ringing }"
                aria-hidden="true"
            >notifications</span>
            @if ($unreadCount > 0)
                <span
                    wire:key="admin-notif-count-{{ (int) $unreadCount }}"
                    :class="{ 'nb-badge-pop': badgePopping }"
                    class="nb-bell-badge"
                    data-testid="admin-notifications-unread-count"
                >
                    {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                </span>
            @endif
        </button>

        {{-- (B) Message under the bell (live incoming toast, isolated from Livewire poll morphs) --}}
        <div
            wire:ignore
            x-data="naatiNotificationBellToast({ userId: {{ (int) $userId }} })"
            x-init="initToast()"
        >
            <div
                x-show="toast && !dropdownOpen"
                x-cloak
                x-transition:enter="nb-toast-enter"
                x-transition:enter-start="nb-toast-enter-start"
                x-transition:enter-end="nb-toast-enter-end"
                x-transition:leave="nb-toast-leave"
                x-transition:leave-start="nb-toast-leave-start"
                x-transition:leave-end="nb-toast-leave-end"
                @mouseenter="pauseToast()"
                @mouseleave="resumeToast()"
                @click="clickToast()"
                role="status"
                aria-live="polite"
                data-testid="admin-bell-toast"
                class="nb-bell-toast"
            >
                <span class="nb-bell-toast__caret" aria-hidden="true"></span>
                <div class="nb-bell-toast__body">
                    <span class="nb-notif-tile" :class="'is-' + (toast?.tone || 'neutral')" aria-hidden="true">
                        <span class="material-symbols-outlined text-[18px]" x-text="toast?.tone === 'payment' ? 'payments' : (toast?.tone === 'amber' ? 'warning' : (toast?.tone === 'delivery' ? 'local_shipping' : 'shopping_bag'))"></span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="nb-bell-toast__title" x-text="toast?.title"></p>
                        <p class="nb-bell-toast__msg" x-text="toast?.message"></p>
                        <a
                            :href="toast?.actionUrl || '/admin/notifications'"
                            @click.stop
                            class="nb-bell-toast__open"
                        >
                            Open
                        </a>
                    </div>
                    <button
                        type="button"
                        @click.stop="dismissToast()"
                        aria-label="Dismiss notification"
                        data-testid="admin-bell-toast-close"
                        class="nb-bell-toast__close"
                    >
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="nb-bell-toast__progress-track" aria-hidden="true">
                    <div
                        class="nb-bell-toast__progress-bar"
                        :style="{
                            width: toastProgressPct + '%',
                            transition: toastHovered ? 'none' : ('width ' + toastRemainingMs + 'ms linear')
                        }"
                    ></div>
                </div>
            </div>
        </div>

        {{-- (A) Bell dropdown panel (max 6 rows, no scrollbar) --}}
        <div
            x-show="open"
            x-cloak
            x-transition:enter="nb-dropdown-enter"
            x-transition:enter-start="nb-dropdown-enter-start"
            x-transition:enter-end="nb-dropdown-enter-end"
            x-transition:leave="nb-dropdown-leave"
            x-transition:leave-start="nb-dropdown-leave-start"
            x-transition:leave-end="nb-dropdown-leave-end"
            class="nb-bell-dropdown"
            role="region"
            aria-label="Notifications panel"
            data-testid="admin-notifications-dropdown"
        >
            <div class="nb-bell-dropdown__head">
                <div class="flex items-center gap-2 min-w-0">
                    <h3 class="nb-bell-dropdown__title">Notifications</h3>
                    @if ($unreadCount > 0)
                        <span class="nb-bell-new-pill" data-testid="admin-notifications-new-pill">
                            {{ $unreadCount > 99 ? '99+' : $unreadCount }} new
                        </span>
                    @endif
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    @if (auth()->user()?->can('notifications.manage') || auth()->user()?->can('delivery-partners.workspace'))
                        <button
                            type="button"
                            wire:click="markAllAsRead"
                            @click.stop
                            @disabled($unreadCount === 0)
                            data-testid="admin-notifications-mark-all-read"
                            class="nb-bell-mark-all disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            Mark all as read
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="toggleSound"
                        aria-pressed="{{ $soundEnabled ? 'true' : 'false' }}"
                        title="{{ $soundEnabled ? 'Mute notification sound' : 'Enable notification sound' }}"
                        aria-label="{{ $soundEnabled ? 'Mute notification sound' : 'Enable notification sound' }}"
                        data-testid="admin-notifications-sound-toggle"
                        class="nb-bell-sound-btn"
                    >
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">
                            {{ $soundEnabled ? 'volume_up' : 'volume_off' }}
                        </span>
                    </button>
                </div>
            </div>

            <div class="nb-bell-filters" role="tablist" aria-label="Filter notifications" @click.stop>
                <button
                    type="button"
                    role="tab"
                    wire:key="bell-tab-all"
                    aria-selected="{{ $filter === 'all' ? 'true' : 'false' }}"
                    wire:click="setFilter('all')"
                    @click.stop
                    data-testid="admin-notifications-filter-all"
                    class="nb-bell-chip {{ $filter === 'all' ? 'is-active' : '' }}"
                >
                    All
                </button>
                <button
                    type="button"
                    role="tab"
                    wire:key="bell-tab-unread"
                    aria-selected="{{ $filter === 'unread' ? 'true' : 'false' }}"
                    wire:click="setFilter('unread')"
                    @click.stop
                    data-testid="admin-notifications-filter-unread"
                    class="nb-bell-chip {{ $filter === 'unread' ? 'is-active' : '' }}"
                >
                    Unread
                </button>
            </div>

            @if ($recent->isEmpty())
                <div class="nb-bell-empty" data-testid="admin-notifications-empty">
                    <span class="nb-bell-empty__icon" aria-hidden="true">
                        <span class="material-symbols-outlined text-[24px]">notifications_paused</span>
                    </span>
                    <p class="nb-bell-empty__title">You are all caught up</p>
                    <p class="nb-bell-empty__desc">New orders and payments will show here.</p>
                </div>
            @else
                <ul class="nb-bell-list" data-testid="admin-notifications-recent-list">
                    @foreach ($recent as $notification)
                        @php
                            $data = is_array($notification->data) ? $notification->data : [];
                            $title = (string) ($data['title'] ?? 'Operational Alert');
                            $message = (string) ($data['message'] ?? '');
                            $actionUrl = is_string($data['action_url'] ?? null) && $data['action_url'] !== '' ? $data['action_url'] : route('admin.notifications.index');
                            $type = (string) ($data['type'] ?? '');
                            $tone = $classifyType($type);
                            $isUnread = $notification->read_at === null;
                            $iconName = match ($tone) {
                                'payment' => 'payments',
                                'amber' => 'warning',
                                'delivery' => 'local_shipping',
                                'order' => 'shopping_bag',
                                default => 'notifications',
                            };
                        @endphp
                        <li
                            wire:key="bell-notification-{{ $notification->id }}"
                            data-notification-id="{{ $notification->id }}"
                            :class="{ 'is-highlighted': highlightedId === '{{ $notification->id }}' }"
                            class="nb-bell-item flex items-center"
                        >
                            <button
                                type="button"
                                wire:click="openNotification('{{ $notification->id }}', {{ Js::from($actionUrl) }})"
                                @click="closeDropdown(false)"
                                class="nb-bell-row flex-1 min-w-0 {{ $isUnread ? 'is-unread' : '' }}"
                                data-testid="admin-bell-row"
                            >
                                <span class="nb-notif-tile is-{{ $tone }}" aria-hidden="true">
                                    <span class="material-symbols-outlined text-[19px]">{{ $iconName }}</span>
                                </span>
                                <span class="nb-bell-row__body">
                                    <span class="nb-bell-row__top">
                                        <span class="nb-bell-row__title">{{ $title }}</span>
                                        <span
                                            class="nb-bell-row__time"
                                            title="{{ $notification->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i:s A') }}"
                                        >
                                            {{ $notification->created_at?->diffForHumans() }}
                                        </span>
                                    </span>
                                    <span class="nb-bell-row__msg">{!! $formatMessageHtml($message) !!}</span>
                                </span>
                                @if ($isUnread)
                                    <span class="nb-unread-dot" aria-label="Unread"></span>
                                @endif
                            </button>
                            @if ($isUnread && (auth()->user()?->can('notifications.manage') || auth()->user()?->can('delivery-partners.workspace')))
                                <button
                                    type="button"
                                    wire:click.stop="markAsRead('{{ $notification->id }}')"
                                    @click.stop
                                    title="Mark as read"
                                    aria-label="Mark as read"
                                    data-testid="admin-bell-mark-read-{{ $notification->id }}"
                                    class="h-8 w-8 mr-1.5 shrink-0 inline-flex items-center justify-center rounded-lg text-outline hover:text-primary hover:bg-surface-container-low transition-colors cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">done</span>
                                </button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="nb-bell-dropdown__foot">
                <span></span>
                <a href="{{ route('admin.notifications.index') }}" class="nb-bell-view-all">
                    View all notifications
                </a>
            </div>
        </div>
    @endif
</div>
