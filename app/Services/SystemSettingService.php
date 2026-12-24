<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SystemSettingService
{
    public const KEY_MINIMUM_ORDER_VALUE_PAISE = 'minimum_order_value_paise';

    public const KEY_MAINTENANCE_MODE = 'maintenance_mode';

    public const KEY_AUTO_ASSIGN_STORE_ENABLED = 'auto_assign_store_enabled';

    public const KEY_AUTO_ASSIGN_DELIVERY_PARTNER_ENABLED = 'auto_assign_delivery_partner_enabled';

    public const KEY_BLOG_FEATURE_ENABLED = 'blog_feature_enabled';

    public const DEFAULT_MINIMUM_ORDER_VALUE_PAISE = 100000;

    public const DEFAULT_MAINTENANCE_MESSAGE = 'Naati Fresh is currently undergoing scheduled maintenance. Please check back shortly.';

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function minimumOrderValuePaise(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_MINIMUM_ORDER_VALUE_PAISE);

        if ($raw === null || ! is_numeric($raw)) {
            return self::DEFAULT_MINIMUM_ORDER_VALUE_PAISE;
        }

        return max(0, (int) $raw);
    }

    /**
     * Reusable Option A rule: discounted product subtotal (excluding delivery charges)
     * must meet or exceed the configured minimum order value.
     *
     * @throws ValidationException
     */
    public function validateMinimumOrderSubtotal(
        int $subtotalPaise,
        int $discountPaise,
        string $field = 'items',
        int $adminAdjustmentPaise = 0,
    ): void {
        $minimumPaise = $this->minimumOrderValuePaise();
        $merchandiseNetPaise = $subtotalPaise - $discountPaise - $adminAdjustmentPaise;

        if ($merchandiseNetPaise < $minimumPaise) {
            $minimumFormatted = number_format($minimumPaise / 100, 2);
            throw ValidationException::withMessages([
                $field => "Minimum order value is ₹{$minimumFormatted} (excluding delivery charges).",
            ]);
        }
    }

    public function updateMinimumOrderValuePaise(User $actor, int $paise): SystemSetting
    {
        if (! $actor->can('settings.update')) {
            abort(403);
        }

        if ($paise < 0) {
            throw ValidationException::withMessages([
                'minimum_order_value' => 'Minimum order value cannot be negative.',
            ]);
        }

        $previous = $this->minimumOrderValuePaise();

        $setting = DB::transaction(function () use ($actor, $paise): SystemSetting {
            $row = SystemSetting::query()->firstOrNew(['key' => self::KEY_MINIMUM_ORDER_VALUE_PAISE]);
            $row->value = (string) $paise;
            $row->updated_by = $actor->id;
            $row->save();

            return $row->fresh('updatedByUser');
        }, 5);

        $this->auditLogger->log(
            action: 'settings.minimum_order_value_updated',
            subject: $setting,
            targetLabel: self::KEY_MINIMUM_ORDER_VALUE_PAISE,
            previousState: ['minimum_order_value_paise' => $previous],
            newState: ['minimum_order_value_paise' => $paise],
        );

        return $setting;
    }

    /**
     * @return array{
     *     enabled: bool,
     *     message: string,
     *     scope_admin_dashboard: bool,
     *     scope_storefront: bool,
     *     end_time: ?string,
     *     updated_by: ?int,
     *     updated_by_name: ?string,
     *     updated_at: ?string,
     * }
     */
    public function maintenanceState(): array
    {
        $setting = SystemSetting::query()
            ->with('updatedByUser')
            ->where('key', self::KEY_MAINTENANCE_MODE)
            ->first();

        $decoded = $setting !== null ? json_decode($setting->value, true) : null;
        $enabled = is_array($decoded) ? (bool) ($decoded['enabled'] ?? false) : false;
        $message = is_array($decoded) && ! empty($decoded['message'])
            ? (string) $decoded['message']
            : self::DEFAULT_MAINTENANCE_MESSAGE;    
        $scopeAdminDashboard = is_array($decoded) ? (bool) ($decoded['scope_admin_dashboard'] ?? true) : true;
        $scopeStorefront = is_array($decoded) ? (bool) ($decoded['scope_storefront'] ?? false) : false;
        $endTime = is_array($decoded) && ! empty($decoded['end_time'])
            ? (string) $decoded['end_time']
            : null;

        if ($enabled && $endTime !== null) {
            try {
                if (Carbon::now('Asia/Kolkata')->greaterThanOrEqualTo(Carbon::parse($endTime, 'Asia/Kolkata'))) {
                    $enabled = false;
                }
            } catch (\Throwable) {
                // Keep enabled if stored end_time cannot be parsed
            }
        }

        return [
            'enabled' => $enabled,
            'message' => $message,
            'scope_admin_dashboard' => $scopeAdminDashboard,
            'scope_storefront' => $scopeStorefront,
            'end_time' => $endTime,
            'updated_by' => $setting?->updated_by,
            'updated_by_name' => $setting?->updatedByUser?->name,
            'updated_at' => $setting?->updated_at?->toDateTimeString(),
        ];
    }

    public function isMaintenanceEnabled(): bool
    {
        return $this->maintenanceState()['enabled'];
    }

    public function updateMaintenanceMode(
        User $actor,
        bool $enabled,
        string $message,
        bool $scopeAdminDashboard = true,
        bool $scopeStorefront = false,
        ?string $endTime = null,
    ): SystemSetting {
        if (! $actor->can('settings.update')) {
            abort(403);
        }

        $cleanMessage = trim($message);
        if ($cleanMessage === '') {
            throw ValidationException::withMessages([
                'maintenance_message' => 'Maintenance message is required.',
            ]);
        }

        $cleanEndTime = $endTime !== null ? trim($endTime) : null;
        if ($cleanEndTime === '') {
            $cleanEndTime = null;
        }

        $previous = $this->maintenanceState();

        $setting = DB::transaction(function () use (
            $actor,
            $enabled,
            $cleanMessage,
            $scopeAdminDashboard,
            $scopeStorefront,
            $cleanEndTime,
        ): SystemSetting {
            $row = SystemSetting::query()->firstOrNew(['key' => self::KEY_MAINTENANCE_MODE]);
            $row->value = json_encode([
                'enabled' => $enabled,
                'message' => $cleanMessage,
                'scope_admin_dashboard' => $scopeAdminDashboard,
                'scope_storefront' => $scopeStorefront,
                'end_time' => $cleanEndTime,
            ], JSON_THROW_ON_ERROR);
            $row->updated_by = $actor->id;
            $row->save();

            return $row->fresh('updatedByUser');
        }, 5);

        $this->auditLogger->log(
            action: $enabled ? 'settings.maintenance_enabled' : 'settings.maintenance_disabled',
            subject: $setting,
            targetLabel: self::KEY_MAINTENANCE_MODE,
            previousState: [
                'enabled' => $previous['enabled'],
                'message' => $previous['message'],
                'scope_admin_dashboard' => $previous['scope_admin_dashboard'],
                'scope_storefront' => $previous['scope_storefront'],
                'end_time' => $previous['end_time'],
            ],
            newState: [
                'enabled' => $enabled,
                'message' => $cleanMessage,
                'scope_admin_dashboard' => $scopeAdminDashboard,
                'scope_storefront' => $scopeStorefront,
                'end_time' => $cleanEndTime,
            ],
        );

        return $setting;
    }

    /**
     * Global Blog feature switch. Enabled unless explicitly turned off. Read live (never cached).
     */
    public function isBlogFeatureEnabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_BLOG_FEATURE_ENABLED) !== '0';
    }

    public function updateBlogFeatureEnabled(User $actor, bool $enabled): SystemSetting
    {
        if (! $actor->can('blogs.update')) {
            abort(403);
        }

        $previous = $this->isBlogFeatureEnabled();

        $setting = DB::transaction(function () use ($actor, $enabled): SystemSetting {
            $row = SystemSetting::query()->firstOrNew(['key' => self::KEY_BLOG_FEATURE_ENABLED]);
            $row->value = $enabled ? '1' : '0';
            $row->updated_by = $actor->id;
            $row->save();

            return $row->fresh('updatedByUser');
        }, 5);

        $this->auditLogger->log(
            action: $enabled ? 'settings.blog_feature_enabled' : 'settings.blog_feature_disabled',
            subject: $setting,
            targetLabel: self::KEY_BLOG_FEATURE_ENABLED,
            previousState: ['enabled' => $previous],
            newState: ['enabled' => $enabled],
        );

        return $setting;
    }

    public function isAutoAssignStoreEnabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_AUTO_ASSIGN_STORE_ENABLED) === '1';
    }

    public function isAutoAssignDeliveryPartnerEnabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_AUTO_ASSIGN_DELIVERY_PARTNER_ENABLED) === '1';
    }

    /**
     * @return array{auto_assign_store_enabled: bool, auto_assign_delivery_partner_enabled: bool}
     */
    public function autoAssignmentSettings(): array
    {
        return [
            'auto_assign_store_enabled' => $this->isAutoAssignStoreEnabled(),
            'auto_assign_delivery_partner_enabled' => $this->isAutoAssignDeliveryPartnerEnabled(),
        ];
    }

    public function updateAutoAssignStore(User $actor, bool $enabled): SystemSetting
    {
        return $this->updateMutuallyExclusiveAutoAssignSetting(
            actor: $actor,
            targetKey: self::KEY_AUTO_ASSIGN_STORE_ENABLED,
            counterKey: self::KEY_AUTO_ASSIGN_DELIVERY_PARTNER_ENABLED,
            enabled: $enabled,
            auditAction: 'settings.auto_assign_store_updated',
        );
    }

    public function updateAutoAssignDeliveryPartner(User $actor, bool $enabled): SystemSetting
    {
        return $this->updateMutuallyExclusiveAutoAssignSetting(
            actor: $actor,
            targetKey: self::KEY_AUTO_ASSIGN_DELIVERY_PARTNER_ENABLED,
            counterKey: self::KEY_AUTO_ASSIGN_STORE_ENABLED,
            enabled: $enabled,
            auditAction: 'settings.auto_assign_delivery_partner_updated',
        );
    }

    private function updateMutuallyExclusiveAutoAssignSetting(
        User $actor,
        string $targetKey,
        string $counterKey,
        bool $enabled,
        string $auditAction,
    ): SystemSetting {
        if (! $actor->can('settings.update')) {
            abort(403);
        }

        $previous = SystemSetting::query()->where('key', $targetKey)->value('value') === '1';

        $setting = DB::transaction(function () use ($actor, $targetKey, $counterKey, $enabled): SystemSetting {
            $row = SystemSetting::query()->firstOrNew(['key' => $targetKey]);
            $row->value = $enabled ? '1' : '0';
            $row->updated_by = $actor->id;
            $row->save();

            // Enforce mutual exclusion: enabling one mode disables the other
            if ($enabled) {
                $counter = SystemSetting::query()->firstOrNew(['key' => $counterKey]);
                $counter->value = '0';
                $counter->updated_by = $actor->id;
                $counter->save();
            }

            return $row->fresh('updatedByUser');
        }, 5);

        $this->auditLogger->log(
            action: $auditAction,
            subject: $setting,
            targetLabel: $targetKey,
            previousState: ['enabled' => $previous],
            newState: ['enabled' => $enabled],
        );

        return $setting;
    }
}
