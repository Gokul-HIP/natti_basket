<?php

namespace App\Support;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Models\NotificationSetting;

class AdminNotificationRegistry
{
    /**
     * @return list<array{
     *     type: AdminNotificationType,
     *     label: string,
     *     description: string,
     *     default_channels: list<string>,
     *     default_roles: list<string>
     * }>
     */
    public static function catalog(): array
    {
        $items = [];

        foreach (AdminNotificationType::cases() as $type) {
            $items[] = [
                'type' => $type,
                'label' => $type->label(),
                'description' => $type->description(),
                'default_channels' => $type->defaultChannels(),
                'default_roles' => array_map(
                    static fn (AdminRole $role): string => $role->value,
                    $type->defaultRecipientRoles(),
                ),
            ];
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    public static function selectableRoleNames(): array
    {
        return [
            AdminRole::Admin->value,
            AdminRole::OrderManager->value,
            AdminRole::AccountsStaff->value,
            AdminRole::DeliveryManager->value,
            AdminRole::LocalStoreManager->value,
            AdminRole::SupportStaff->value,
        ];
    }

    public static function settingFor(AdminNotificationType $type): NotificationSetting
    {
        $setting = NotificationSetting::query()->where('type_key', $type->value)->first();

        if ($setting !== null) {
            return $setting;
        }

        return NotificationSetting::query()->create([
            'type_key' => $type->value,
            'enabled' => true,
            'channels' => $type->defaultChannels(),
            'recipient_roles' => array_map(
                static fn (AdminRole $role): string => $role->value,
                $type->defaultRecipientRoles(),
            ),
            'email_enabled' => in_array('mail', $type->defaultChannels(), true),
            'updated_by' => null,
        ]);
    }
}
