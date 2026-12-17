<div
    @if ($canView && $userId)
        wire:key="admin-notif-bell-{{ $userId }}-{{ $unreadCount }}-{{ $recent->pluck('id')->join('-') }}"
        x-data="naatiNotificationRealtime({
            userId: {{ (int) $userId }},
            soundEnabled: @js($soundEnabled),
            knownIds: @js($recent->pluck('id')->values()->all()),
            initialUnread: {{ (int) $unreadCount }},
        })"
        x-init="boot()"
        @admin-notifications-sound-updated.window="soundEnabled = $event.detail.enabled"
    @endif
>
    @if ($canView)
        <x-admin.dropdown width="w-96" align="right">
            <x-slot:trigger>
                <button
                    type="button"
                    class="relative p-2 rounded-lg text-outline hover:text-on-surface hover:bg-surface-container-low transition-colors cursor-pointer"
                    aria-label="Notifications"
                    data-testid="admin-notifications-bell"
                >
                    <span class="material-symbols-outlined text-[22px]">notifications</span>
                    <span
                        wire:key="admin-notif-count-{{ (int) $unreadCount }}"
                        class="absolute top-1 right-1 min-w-4 h-4 px-1 rounded-full flex items-center justify-center font-data-mono text-[10px] font-bold border border-border-subtle {{ $unreadCount > 0 ? 'bg-danger text-white' : 'bg-surface-container-high text-primary' }}"
                        data-testid="admin-notifications-unread-count"
                    >
                        {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                    </span>
                </button>
            </x-slot:trigger>

            <div class="px-4 py-2.5 border-b border-border-subtle flex items-center justify-between gap-2">
                <span class="font-title-sm text-body-md text-primary">Notifications</span>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        wire:click="toggleSound"
                        class="p-1.5 rounded-lg text-outline hover:text-on-surface hover:bg-surface-container-low transition-colors"
                        title="{{ $soundEnabled ? 'Mute notification sound' : 'Enable notification sound' }}"
                        aria-label="{{ $soundEnabled ? 'Mute notification sound' : 'Enable notification sound' }}"
                        data-testid="admin-notifications-sound-toggle"
                    >
                        <span class="material-symbols-outlined text-[18px]">
                            {{ $soundEnabled ? 'volume_up' : 'volume_off' }}
                        </span>
                    </button>
                    @if ($unreadCount > 0 && auth()->user()?->can('notifications.manage'))
                        <button
                            type="button"
                            wire:click="markAllAsRead"
                            class="font-body-sm text-outline hover:text-primary"
                            data-testid="admin-notifications-mark-all-read"
                        >
                            Mark all read
                        </button>
                    @endif
                    <a href="{{ route('admin.notifications.index') }}" class="font-body-sm text-secondary hover:underline">
                        View all
                    </a>
                </div>
            </div>

            @if ($canView && $userId)
                <div
                    class="px-4 py-3 border-b border-border-subtle space-y-2"
                    data-testid="admin-notifications-browser-permission"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-title-sm text-primary flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[18px]">notifications_active</span>
                                <span>Browser notifications</span>
                            </p>
                            <p class="font-body-sm text-outline mt-1" data-testid="admin-notifications-browser-permission-status">
                                <template x-if="browserPermission === 'granted'">
                                    <span>Enabled — desktop alerts when this tab is in the background.</span>
                                </template>
                                <template x-if="browserPermission === 'denied'">
                                    <span>
                                        Blocked for this site. In Chrome: click the lock/tune icon beside the URL → Site settings → Notifications → Allow
                                        (or chrome://settings/content/notifications).
                                    </span>
                                </template>
                                <template x-if="browserPermission === 'default'">
                                    <span>Not enabled yet. Click Enable to show Chrome’s permission prompt.</span>
                                </template>
                                <template x-if="browserPermission === 'unsupported'">
                                    <span>This browser does not support desktop notifications.</span>
                                </template>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="shrink-0 font-body-sm px-2.5 py-1.5 rounded-lg border border-border-subtle hover:bg-surface-container-low transition-colors disabled:opacity-50"
                            data-testid="admin-notifications-browser-permission-enable"
                            aria-label="Enable Browser Notifications"
                            title="Enable Browser Notifications"
                            x-show="browserPermission === 'default'"
                            x-cloak
                            :disabled="browserBusy"
                            @click.stop.prevent="enableBrowserNotifications()"
                        >
                            Enable
                        </button>
                        <span
                            class="shrink-0 font-label-sm uppercase tracking-wide text-secondary"
                            x-show="browserPermission === 'granted'"
                            x-cloak
                            data-testid="admin-notifications-browser-permission-enabled"
                        >
                            On
                        </span>
                        <span
                            class="shrink-0 font-label-sm uppercase tracking-wide text-danger"
                            x-show="browserPermission === 'denied'"
                            x-cloak
                            data-testid="admin-notifications-browser-permission-blocked"
                        >
                            Blocked
                        </span>
                    </div>
                </div>
            @endif

            @if ($recent->isEmpty())
                <div class="px-4 py-5 text-center space-y-1.5" data-testid="admin-notifications-empty">
                    <span class="material-symbols-outlined text-[26px] text-secondary">notifications_paused</span>
                    <p class="font-body-sm text-on-surface font-medium">No unread notifications</p>
                    <p class="font-body-sm text-outline">
                        New operational alerts will appear here until marked read.
                    </p>
                </div>
            @else
                <ul class="max-h-80 overflow-y-auto divide-y divide-border-subtle" data-testid="admin-notifications-recent-list">
                    @foreach ($recent as $notification)
                        @php
                            $data = is_array($notification->data) ? $notification->data : [];
                            $title = (string) ($data['title'] ?? 'Operational Alert');
                            $message = (string) ($data['message'] ?? '');
                            $actionUrl = $data['action_url'] ?? null;
                        @endphp
                        <li wire:key="bell-notification-{{ $notification->id }}" class="px-4 py-3 bg-primary-container/10" data-notification-id="{{ $notification->id }}">
                            <div class="space-y-1">
                                <p class="font-title-sm text-primary truncate">{{ $title }}</p>
                                <p class="font-body-sm text-on-surface-variant line-clamp-2">{{ $message }}</p>
                                <div class="flex items-center justify-between gap-2 pt-1">
                                    <span class="font-data-mono text-[11px] text-outline">
                                        {{ $notification->created_at?->diffForHumans() }}
                                    </span>
                                    <div class="flex items-center gap-2">
                                        @if (is_string($actionUrl) && $actionUrl !== '')
                                            <a href="{{ $actionUrl }}" class="font-body-sm text-secondary hover:underline">Open</a>
                                        @endif
                                        @if (auth()->user()?->can('notifications.manage'))
                                            <button
                                                type="button"
                                                class="font-body-sm text-outline hover:text-primary"
                                                wire:click="markAsRead('{{ $notification->id }}')"
                                                data-testid="admin-notifications-mark-read"
                                            >
                                                Read
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.dropdown>
    @endif
</div>
