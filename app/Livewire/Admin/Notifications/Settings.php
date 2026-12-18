<?php

namespace App\Livewire\Admin\Notifications;

use App\Enums\AdminNotificationType;
use App\Models\NotificationSetting;
use App\Support\AdminNotificationRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Settings extends Component
{
    /**
     * @var array<string, array{enabled: bool, email_enabled: bool, channels: list<string>, recipient_roles: list<string>}>
     */
    public array $rows = [];

    public function mount(): void
    {
        Gate::authorize('notifications.settings.view');

        foreach (AdminNotificationType::cases() as $type) {
            $setting = AdminNotificationRegistry::settingFor($type);
            $channels = is_array($setting->channels) ? array_values($setting->channels) : $type->defaultChannels();
            $roles = is_array($setting->recipient_roles) ? array_values($setting->recipient_roles) : [];

            $this->rows[$this->rowKey($type)] = [
                'enabled' => (bool) $setting->enabled,
                'email_enabled' => (bool) $setting->email_enabled,
                'channels' => $channels,
                'recipient_roles' => $roles,
            ];
        }
    }

    public function save(): void
    {
        Gate::authorize('notifications.settings.update');

        $selectableRoles = AdminNotificationRegistry::selectableRoleNames();

        $rules = [
            'rows' => ['required', 'array'],
            'rows.*.enabled' => ['required', 'boolean'],
            'rows.*.email_enabled' => ['required', 'boolean'],
            'rows.*.channels' => ['required', 'array', 'min:1'],
            'rows.*.channels.*' => ['required', 'string', Rule::in(['database', 'mail'])],
        ];

        foreach ($this->rows as $rowKey => $row) {
            $type = $this->typeFromRowKey((string) $rowKey);
            if ($type->usesAssignmentRecipients()) {
                $rules['rows.'.$rowKey.'.recipient_roles'] = ['nullable', 'array'];
            } else {
                $rules['rows.'.$rowKey.'.recipient_roles'] = ['required', 'array', 'min:1'];
                $rules['rows.'.$rowKey.'.recipient_roles.*'] = ['required', 'string', Rule::in($selectableRoles)];
            }
        }

        $this->validate($rules);

        foreach ($this->rows as $rowKey => $row) {
            $type = $this->typeFromRowKey((string) $rowKey);
            $channels = array_values(array_unique($row['channels']));

            if (! in_array('database', $channels, true)) {
                $channels[] = 'database';
            }

            if ($row['email_enabled'] && ! in_array('mail', $channels, true)) {
                $channels[] = 'mail';
            }

            if (! $row['email_enabled']) {
                $channels = array_values(array_filter($channels, static fn (string $channel): bool => $channel !== 'mail'));
            }

            $roles = $type->usesAssignmentRecipients()
                ? array_map(static fn ($role) => $role->value, $type->defaultRecipientRoles())
                : array_values(array_unique($row['recipient_roles']));

            NotificationSetting::query()->updateOrCreate(
                ['type_key' => $type->value],
                [
                    'enabled' => (bool) $row['enabled'],
                    'email_enabled' => (bool) $row['email_enabled'],
                    'channels' => array_values($channels),
                    'recipient_roles' => $roles,
                    'updated_by' => auth()->id(),
                ],
            );
        }

        $this->dispatch('naati-toast', type: 'success', title: 'Notification Settings Saved', message: 'Delivery rules updated for Admin alerts.');
    }

    public function render(): View
    {
        return view('livewire.admin.notifications.settings', [
            'catalog' => AdminNotificationRegistry::catalog(),
            'roleOptions' => AdminNotificationRegistry::selectableRoleNames(),
            'rowKeys' => collect(AdminNotificationType::cases())
                ->mapWithKeys(fn (AdminNotificationType $type): array => [$type->value => $this->rowKey($type)])
                ->all(),
        ])->layout('layouts.admin', [
            'title' => 'Notification Settings',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Notifications', 'route' => 'admin.notifications.index'],
                ['label' => 'Settings'],
            ],
        ]);
    }

    private function rowKey(AdminNotificationType $type): string
    {
        return str_replace('.', '__', $type->value);
    }

    private function typeFromRowKey(string $rowKey): AdminNotificationType
    {
        return AdminNotificationType::from(str_replace('__', '.', $rowKey));
    }
}
