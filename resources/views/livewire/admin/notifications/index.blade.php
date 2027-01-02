@php
    use App\Enums\AdminNotificationType;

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

    $tz = config('app.timezone');
    $groupedNotifications = $notifications->getCollection()->groupBy(function ($notification) use ($tz): string {
        $dt = $notification->created_at?->timezone($tz);
        if ($dt === null) {
            return 'Earlier';
        }
        if ($dt->isToday()) {
            return 'Today';
        }
        if ($dt->isYesterday()) {
            return 'Yesterday';
        }

        return $dt->format('d M Y');
    });
@endphp

<div class="space-y-6" wire:poll.30s="refreshInbox">
    <div class="nb-nc-header">
        <div class="min-w-0">
            <h1 class="font-display text-2xl font-bold text-[var(--nb-text-primary)] tracking-tight">
                Notification Centre
            </h1>
            <p class="text-sm text-[var(--nb-text-muted)] mt-1">
                Operational alerts for orders, payments, refunds, delivery, and agronomist reviews.
            </p>
        </div>

        <div class="nb-nc-header__controls">
            <div
                class="nb-bell-pref"
                data-testid="admin-bell-toast-setting"
                x-data="{
                    userId: {{ (int) $userId }},
                    enabled: window.naatiAdminBellSetting ? window.naatiAdminBellSetting.read({{ (int) $userId }}) : true,
                    saved: false,
                    savedTimer: null,
                    toggle() {
                        this.enabled = !this.enabled;
                        if (window.naatiAdminBellSetting) {
                            window.naatiAdminBellSetting.write(this.userId, this.enabled);
                        }
                        this.saved = true;
                        if (this.savedTimer) window.clearTimeout(this.savedTimer);
                        this.savedTimer = window.setTimeout(() => { this.saved = false; }, 1800);
                    }
                }"
            >
                <div class="nb-bell-pref__row">
                    <div class="min-w-0">
                        <span id="bell-toast-switch-label" class="nb-bell-pref__label">Message under the bell</span>
                        <p class="nb-bell-pref__help">Shows the newest notification for 5 seconds under the bell when it arrives.</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span
                            x-show="saved"
                            x-cloak
                            data-testid="admin-bell-toast-saved"
                            class="nb-bell-pref__saved"
                        >
                            Saved
                        </span>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="enabled ? 'true' : 'false'"
                            aria-labelledby="bell-toast-switch-label"
                            @click="toggle()"
                            :class="{ 'is-on': enabled }"
                            data-testid="admin-bell-toast-switch"
                            class="nb-switch"
                        >
                            <span class="nb-switch__thumb" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="nb-nc-header__buttons">
                @can('notifications.settings.view')
                    <x-admin.button
                        variant="secondary"
                        size="sm"
                        icon="settings"
                        :href="route('admin.notifications.settings')"
                    >
                        Settings
                    </x-admin.button>
                @endcan
                @can('notifications.manage')
                    <button
                        type="button"
                        wire:click="markAllAsRead"
                        wire:loading.attr="disabled"
                        @disabled($unreadCount === 0)
                        data-testid="admin-nc-mark-all-read"
                        class="nb-nc-markall-btn {{ $unreadCount === 0 ? 'is-disabled' : '' }}"
                    >
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">done_all</span>
                        <span>Mark all read</span>
                    </button>
                @endcan
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
        {{-- Left 2/3: Inbox --}}
        <section class="lg:col-span-2 nb-nc-card" aria-label="Notification Inbox">
            <div class="nb-nc-card__head">
                <div class="flex items-center gap-2.5 min-w-0">
                    <h2 class="nb-nc-card__title">Inbox</h2>
                    <span class="nb-bell-new-pill">{{ $unreadCount }} unread</span>
                </div>

                <div class="nb-segmented" role="tablist" aria-label="Filter notification read status">
                    @foreach (['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $key => $label)
                        <button
                            type="button"
                            role="tab"
                            aria-selected="{{ $statusFilter === $key ? 'true' : 'false' }}"
                            wire:click="setStatusFilter('{{ $key }}')"
                            data-testid="admin-nc-filter-{{ $key }}"
                            class="nb-segmented__btn {{ $statusFilter === $key ? 'is-active' : '' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($notifications->count() > 0)
                <div class="nb-nc-groups">
                    @foreach ($groupedNotifications as $dayLabel => $dayItems)
                        <div class="nb-nc-day" wire:key="nc-day-{{ Str::slug($dayLabel) }}">
                            <div class="nb-nc-day__label">{{ $dayLabel }}</div>
                            <ul class="nb-nc-list">
                                @foreach ($dayItems as $notification)
                                    @php
                                        $data = is_array($notification->data) ? $notification->data : [];
                                        $title = (string) ($data['title'] ?? 'Operational Alert');
                                        $message = (string) ($data['message'] ?? '');
                                        $actionUrl = $data['action_url'] ?? null;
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
                                        wire:key="admin-notification-{{ $notification->id }}"
                                        class="nb-nc-row {{ $isUnread ? 'is-unread' : '' }}"
                                        data-testid="admin-notification-row"
                                    >
                                        <span class="nb-notif-tile nb-notif-tile--lg is-{{ $tone }}" aria-hidden="true">
                                            <span class="material-symbols-outlined text-[20px]">{{ $iconName }}</span>
                                        </span>

                                        <div class="nb-nc-row__body">
                                            <div class="nb-nc-row__top">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <p class="nb-nc-row__title">{{ $title }}</p>
                                                    @if ($isUnread)
                                                        <span class="nb-unread-dot" aria-label="Unread"></span>
                                                    @endif
                                                </div>
                                                <span
                                                    class="nb-nc-row__time"
                                                    title="{{ $notification->created_at?->timezone($tz)->format('d M Y, h:i:s A') }}"
                                                >
                                                    {{ $notification->created_at?->diffForHumans() }}
                                                </span>
                                            </div>
                                            <p class="nb-nc-row__msg">{!! $formatMessageHtml($message) !!}</p>
                                        </div>

                                        <div class="nb-nc-row__actions">
                                            @if (is_string($actionUrl) && $actionUrl !== '')
                                                <a href="{{ $actionUrl }}" class="nb-nc-open-btn">
                                                    Open
                                                </a>
                                            @endif
                                            @if ($isUnread)
                                                @can('notifications.manage')
                                                    <button
                                                        type="button"
                                                        wire:click="markAsRead('{{ $notification->id }}')"
                                                        title="Mark as read"
                                                        aria-label="Mark {{ $title }} as read"
                                                        data-testid="admin-nc-mark-read"
                                                        class="nb-nc-read-icon-btn"
                                                    >
                                                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">done</span>
                                                    </button>
                                                @endcan
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
                <div class="nb-nc-pager">
                    <x-admin.pagination :paginator="$notifications" />
                </div>
            @else
                <div class="nb-bell-empty py-12" data-testid="admin-nc-empty">
                    <span class="nb-bell-empty__icon" aria-hidden="true">
                        <span class="material-symbols-outlined text-[24px]">notifications_paused</span>
                    </span>
                    <p class="nb-bell-empty__title">
                        {{ $statusFilter === 'unread' ? 'No unread notifications' : 'You are all caught up' }}
                    </p>
                    <p class="nb-bell-empty__desc">
                        {{ $statusFilter === 'unread' ? 'All operational alerts have been reviewed.' : 'New orders and payments will show here.' }}
                    </p>
                </div>
            @endif
        </section>

        {{-- Right 1/3: Delivery Log (collapsed behind disclosure on mobile <1024px) --}}
        <aside class="lg:col-span-1 nb-nc-log-wrap" x-data="{ openLog: false }">
            <button
                type="button"
                @click="openLog = !openLog"
                :aria-expanded="openLog ? 'true' : 'false'"
                class="nb-nc-log-disclosure lg:hidden"
                data-testid="admin-nc-log-disclosure"
            >
                <span class="font-semibold text-sm text-[var(--nb-text-primary)]">Delivery log</span>
                <span class="material-symbols-outlined text-[20px] text-[var(--nb-text-muted)] transition-transform" :class="{ 'rotate-180': openLog }" aria-hidden="true">expand_more</span>
            </button>

            <section class="nb-nc-card nb-nc-log-card" :class="{ 'is-mobile-open': openLog }" aria-label="Delivery Log">
                <div class="nb-nc-card__head nb-nc-card__head--stack">
                    <div>
                        <h2 class="nb-nc-card__title">Delivery Log</h2>
                        <p class="text-xs text-[var(--nb-text-muted)] mt-0.5">Channel delivery attempts</p>
                    </div>
                    <div class="nb-log-pills" role="tablist" aria-label="Filter delivery log status">
                        <button
                            type="button"
                            role="tab"
                            aria-selected="{{ $logStatusFilter === '' ? 'true' : 'false' }}"
                            wire:click="setLogStatusFilter('')"
                            data-testid="admin-log-filter-all"
                            class="nb-log-pill {{ $logStatusFilter === '' ? 'is-active' : '' }}"
                        >
                            All
                        </button>
                        @foreach ($logStatusOptions as $statusValue => $statusLabel)
                            <button
                                type="button"
                                role="tab"
                                aria-selected="{{ $logStatusFilter === $statusValue ? 'true' : 'false' }}"
                                wire:click="setLogStatusFilter('{{ $statusValue }}')"
                                data-testid="admin-log-filter-{{ $statusValue }}"
                                class="nb-log-pill {{ $logStatusFilter === $statusValue ? 'is-active' : '' }}"
                            >
                                {{ $statusLabel }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($logs->count() > 0)
                    <ul class="nb-log-list">
                        @foreach ($logs as $log)
                            @php
                                $rawType = (string) $log->notification_type;
                                $readableType = AdminNotificationType::tryFrom($rawType)?->label()
                                    ?? ucwords(str_replace(['.', '_'], ' ', $rawType));
                                $statusVal = $log->status?->value ?? (string) $log->getRawOriginal('status');
                                $statusLabel = $log->status?->label() ?? ucfirst($statusVal);
                                $pillTone = match ($statusVal) {
                                    'sent' => 'is-sent',
                                    'queued' => 'is-queued',
                                    'failed' => 'is-failed',
                                    default => 'is-skipped',
                                };
                            @endphp
                            <li wire:key="notification-log-{{ $log->id }}" class="nb-log-row" data-testid="notification-log-row">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="nb-log-row__event" title="{{ $rawType }}">
                                            {{ $readableType }}
                                            <span class="sr-only">{{ $rawType }}</span>
                                        </p>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                            <span class="nb-channel-chip">{{ ucfirst((string) $log->channel) }}</span>
                                            <span class="text-xs text-[var(--nb-text-muted)] truncate">{{ $log->notifiable?->name ?? 'System' }}</span>
                                        </div>
                                    </div>
                                    <span class="nb-status-pill {{ $pillTone }}">{{ $statusLabel }}</span>
                                </div>
                                @if ($log->error)
                                    <p class="text-xs text-[var(--nb-danger-text)] mt-1.5">{{ $log->error }}</p>
                                @endif
                                <p class="nb-log-row__time">
                                    {{ $log->created_at?->timezone($tz)->format('d M Y, h:i:s A') }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                    <div class="nb-nc-pager">
                        <x-admin.pagination :paginator="$logs" />
                    </div>
                @else
                    <div class="nb-bell-empty py-8">
                        <span class="nb-bell-empty__icon" aria-hidden="true">
                            <span class="material-symbols-outlined text-[22px]">receipt_long</span>
                        </span>
                        <p class="nb-bell-empty__title">No Delivery Attempts</p>
                        <p class="nb-bell-empty__desc">Channel delivery history will appear after alerts are dispatched.</p>
                    </div>
                @endif
            </section>
        </aside>
    </div>
</div>
