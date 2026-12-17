<div class="space-y-6">
    <x-admin.page-header
        title="Notification Centre"
        subtitle="Operational alerts for orders, payments, refunds, delivery, and agronomist reviews."
        :breadcrumbs="[['label' => 'Administration'], ['label' => 'Notifications']]"
    >
        <x-slot:actions>
            <div class="flex flex-wrap items-center gap-2">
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
                    <x-admin.button
                        variant="primary"
                        size="sm"
                        icon="done_all"
                        wire:click="markAllAsRead"
                        wire:loading.attr="disabled"
                    >
                        Mark All Read
                    </x-admin.button>
                @endcan
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="xl:col-span-2 space-y-4">
            <div class="bg-card rounded-card border border-card-border p-4 shadow-card flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-title-sm text-primary">Inbox</p>
                    <p class="font-body-sm text-outline">{{ $unreadCount }} unread</p>
                </div>
                <x-admin.select
                    wire:model.live="statusFilter"
                    :options="['all' => 'All', 'unread' => 'Unread', 'read' => 'Read']"
                    aria-label="Filter notification read status"
                    class="w-full sm:w-48"
                />
            </div>

            <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
                @if ($notifications->count() > 0)
                    <ul class="divide-y divide-border-subtle">
                        @foreach ($notifications as $notification)
                            @php
                                $data = is_array($notification->data) ? $notification->data : [];
                                $title = (string) ($data['title'] ?? 'Operational Alert');
                                $message = (string) ($data['message'] ?? '');
                                $actionUrl = $data['action_url'] ?? null;
                                $isUnread = $notification->read_at === null;
                            @endphp
                            <li
                                wire:key="admin-notification-{{ $notification->id }}"
                                class="p-4 {{ $isUnread ? 'bg-primary-container/10' : '' }}"
                                data-testid="admin-notification-row"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex items-center gap-2">
                                            <p class="font-title-sm text-primary truncate">{{ $title }}</p>
                                            @if ($isUnread)
                                                <x-admin.badge variant="new">Unread</x-admin.badge>
                                            @endif
                                        </div>
                                        <p class="font-body-sm text-on-surface-variant">{{ $message }}</p>
                                        <p class="font-data-mono text-xs text-outline">
                                            {{ $notification->created_at?->format('d M Y H:i') }}
                                        </p>
                                    </div>
                                    <div class="flex flex-col items-end gap-2 shrink-0">
                                        @if (is_string($actionUrl) && $actionUrl !== '')
                                            <a href="{{ $actionUrl }}" class="font-body-sm text-secondary hover:underline">Open</a>
                                        @endif
                                        @if ($isUnread)
                                            @can('notifications.manage')
                                                <button
                                                    type="button"
                                                    class="font-body-sm text-outline hover:text-primary"
                                                    wire:click="markAsRead('{{ $notification->id }}')"
                                                >
                                                    Mark read
                                                </button>
                                            @endcan
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <x-admin.pagination :paginator="$notifications" />
                @else
                    <x-admin.empty-state
                        icon="notifications"
                        title="No Notifications"
                        description="Operational alerts will appear here when Phase 1 events fire."
                    />
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
                <div class="flex items-center justify-between gap-3 mb-3">
                    <div>
                        <p class="font-title-sm text-primary">Delivery Log</p>
                        <p class="font-body-sm text-outline">Queued, sent, failed, and skipped attempts</p>
                    </div>
                </div>
                <x-admin.select
                    wire:model.live="logStatusFilter"
                    :options="$logStatusOptions"
                    placeholder="All statuses"
                    aria-label="Filter delivery log status"
                />
            </div>

            <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
                @if ($logs->count() > 0)
                    <ul class="divide-y divide-border-subtle">
                        @foreach ($logs as $log)
                            <li wire:key="notification-log-{{ $log->id }}" class="p-3 space-y-1" data-testid="notification-log-row">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="font-data-mono text-xs text-primary truncate">{{ $log->notification_type }}</p>
                                    <x-admin.badge :variant="$log->status?->badgeVariant() ?? 'neutral'">
                                        {{ $log->status?->label() ?? $log->getRawOriginal('status') }}
                                    </x-admin.badge>
                                </div>
                                <p class="font-body-sm text-on-surface-variant truncate">
                                    {{ $log->channel }} · {{ $log->notifiable?->name ?? 'System' }}
                                </p>
                                @if ($log->error)
                                    <p class="font-body-sm text-danger">{{ $log->error }}</p>
                                @endif
                                <p class="font-data-mono text-[11px] text-outline">
                                    {{ $log->created_at?->format('d M Y H:i:s') }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                    <x-admin.pagination :paginator="$logs" />
                @else
                    <x-admin.empty-state
                        icon="receipt_long"
                        title="No Delivery Attempts"
                        description="Channel delivery history will appear after alerts are dispatched."
                    />
                @endif
            </div>
        </div>
    </div>
</div>
