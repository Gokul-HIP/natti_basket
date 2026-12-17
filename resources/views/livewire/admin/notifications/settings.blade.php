<div class="space-y-6">
    <x-admin.page-header
        title="Notification Settings"
        subtitle="Enable types, choose in-app/email channels, and assign recipient roles."
        :breadcrumbs="[
            ['label' => 'Administration'],
            ['label' => 'Notifications', 'route' => 'admin.notifications.index'],
            ['label' => 'Settings'],
        ]"
    >
        <x-slot:actions>
            @can('notifications.settings.update')
                <x-admin.button
                    variant="primary"
                    size="sm"
                    icon="save"
                    wire:click="save"
                    wire:loading.attr="disabled"
                >
                    Save Settings
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <div class="space-y-4">
        <div
            class="bg-card rounded-card border border-card-border p-4 shadow-card flex flex-wrap items-center justify-between gap-3"
            data-testid="admin-settings-browser-notifications"
            x-data="{
                permission: (typeof window.Notification === 'function') ? (window.Notification.permission || 'default') : 'unsupported',
                busy: false,
                request() {
                    if (this.busy || typeof window.Notification !== 'function') return;
                    if (this.permission === 'granted' || this.permission === 'denied') return;
                    this.busy = true;
                    Promise.resolve(window.Notification.requestPermission())
                        .then((perm) => { this.permission = perm || window.Notification.permission; })
                        .finally(() => { this.busy = false; });
                }
            }"
        >
            <div class="min-w-0">
                <p class="font-title-sm text-primary flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">notifications_active</span>
                    <span>Browser notifications</span>
                </p>
                <p class="font-body-sm text-outline mt-1">Desktop alerts when this tab is in the background.</p>
                <p class="text-xs text-outline mt-1" x-show="permission === 'denied'" x-cloak>
                    Blocked in browser site settings. Allow notifications for this origin in your browser preferences.
                </p>
            </div>
            <div class="shrink-0">
                <button
                    type="button"
                    class="nb-nc-open-btn"
                    x-show="permission === 'default'"
                    x-cloak
                    :disabled="busy"
                    @click="request()"
                    data-testid="admin-settings-browser-enable"
                >
                    Enable
                </button>
                <span x-show="permission === 'granted'" x-cloak class="nb-status-pill is-sent">Enabled</span>
                <span x-show="permission === 'denied'" x-cloak class="nb-status-pill is-failed">Blocked</span>
                <span x-show="permission === 'unsupported'" x-cloak class="nb-status-pill is-skipped">Unsupported</span>
            </div>
        </div>

        @foreach ($catalog as $item)
            @php
                $typeKey = $item['type']->value;
                $rowKey = $rowKeys[$typeKey] ?? str_replace('.', '__', $typeKey);
                $row = $rows[$rowKey] ?? ['enabled' => true, 'email_enabled' => false, 'channels' => ['database'], 'recipient_roles' => []];
            @endphp
            <div
                wire:key="notification-setting-{{ $rowKey }}"
                class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-4"
                data-testid="notification-setting-row"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-title-sm text-primary">{{ $item['label'] }}</p>
                        <p class="font-body-sm text-outline mt-1">{{ $item['description'] }}</p>
                        <p class="font-data-mono text-xs text-outline mt-1">{{ $typeKey }}</p>
                    </div>
                    <label class="inline-flex items-center gap-2 font-body-sm text-on-surface">
                        <input
                            type="checkbox"
                            wire:model="rows.{{ $rowKey }}.enabled"
                            class="rounded border-input-border text-primary focus:ring-input-focus"
                            @disabled(! auth()->user()?->can('notifications.settings.update'))
                        >
                        Enabled
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <p class="font-label-sm text-outline uppercase tracking-wide">Channels</p>
                        <label class="flex items-center gap-2 font-body-sm">
                            <input type="checkbox" value="database" wire:model="rows.{{ $rowKey }}.channels" class="rounded border-input-border" @disabled(true)>
                            In-app (database)
                        </label>
                        <label class="flex items-center gap-2 font-body-sm">
                            <input
                                type="checkbox"
                                wire:model="rows.{{ $rowKey }}.email_enabled"
                                class="rounded border-input-border"
                                @disabled(! auth()->user()?->can('notifications.settings.update'))
                            >
                            Email for critical delivery
                        </label>
                    </div>

                    <div class="space-y-2">
                        <p class="font-label-sm text-outline uppercase tracking-wide">Recipients</p>
                        @if ($item['type']->usesAssignmentRecipients())
                            <x-admin.alert type="info" title="Assignment-targeted recipients">
                                Role checkboxes cannot override this type. Delivery goes only to the assigned store managers or the assigned delivery partner user.
                            </x-admin.alert>
                        @else
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach ($roleOptions as $roleName)
                                    <label class="flex items-center gap-2 font-body-sm">
                                        <input
                                            type="checkbox"
                                            value="{{ $roleName }}"
                                            wire:model="rows.{{ $rowKey }}.recipient_roles"
                                            class="rounded border-input-border"
                                            @disabled(! auth()->user()?->can('notifications.settings.update'))
                                        >
                                        {{ $roleName }}
                                    </label>
                                @endforeach
                            </div>
                            @error('rows.'.$rowKey.'.recipient_roles')
                                <p class="font-body-sm text-danger">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
