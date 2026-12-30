<?php

namespace App\Services;

use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for subscription module settings stored in system_settings.
 */
class SubscriptionSettings
{
    public const KEY_ENABLED = 'subscription.enabled';

    public const KEY_PLAN_DAYS = 'subscription.plan_days';

    public const KEY_DELIVERY_CHARGE_ENABLED = 'subscription.delivery_charge_enabled';

    public const KEY_DELIVERY_CHARGE_AMOUNT_PAISE = 'subscription.delivery_charge_amount_paise';

    public const KEY_WEEK_START_DAY = 'subscription.week_start_day';

    public const KEY_SAME_DAY_CUTOFF_TIME = 'subscription.same_day_cutoff_time';

    public const KEY_NOTICE_CUTOFF_TIME = 'subscription.notice_cutoff_time';

    public const KEY_MAX_PAUSE_DAYS = 'subscription.max_pause_days';

    public const KEY_AUTO_ASSIGN_STORE = 'subscription.auto_assign_store';

    public static function enabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_ENABLED) === '1';
    }

    /**
     * Maximum members supported by the storefront stepper.
     */
    public const MAX_MEMBERS = 10;

    /**
     * List of reasons preventing subscriptions from being visible to customers.
     *
     * @return list<array{code: string, label: string, section: string}>
     */
    public static function availabilityIssues(): array
    {
        $issues = [];

        if (! self::enabled()) {
            $issues[] = [
                'code' => 'feature_disabled',
                'label' => 'Feature disabled',
                'section' => 'general',
            ];
        }

        $hasTier1 = SubscriptionPriceTier::query()
            ->where('is_active', true)
            ->where('members', 1)
            ->exists();

        if (! $hasTier1) {
            $issues[] = [
                'code' => 'missing_tier_1',
                'label' => 'No active price tier for 1 member',
                'section' => 'tiers',
            ];
        }

        $hasAnyMapped = SubscriptionSlot::query()
            ->whereNotNull('order_slot')
            ->exists();

        if (! $hasAnyMapped) {
            $issues[] = [
                'code' => 'no_slot_mapped',
                'label' => 'No slot mapped to an order slot',
                'section' => 'slots',
            ];
        } else {
            $hasActiveMapped = SubscriptionSlot::query()
                ->where('is_active', true)
                ->whereNotNull('order_slot')
                ->exists();

            if (! $hasActiveMapped) {
                $issues[] = [
                    'code' => 'no_active_mapped_slot',
                    'label' => 'No active slot mapped to an order slot',
                    'section' => 'slots',
                ];
            }
        }

        return $issues;
    }

    /**
     * True only when subscriptions are switched on, at least one active price tier exists
     * (including tier 1), and at least one active delivery slot is mapped to an order DeliverySlot.
     * Short-circuits on feature flag so storefront pages run zero extra queries when disabled.
     */
    public static function isAvailableForCustomers(): bool
    {
        if (! self::enabled()) {
            return false;
        }

        return SubscriptionPriceTier::query()
            ->where('is_active', true)
            ->where('members', 1)
            ->exists()
            && SubscriptionSlot::query()
                ->where('is_active', true)
                ->whereNotNull('order_slot')
                ->exists();
    }

    /**
     * Tier-1 price in paise for "from ₹X" CTAs, or null if not configured.
     */
    public static function fromPricePaise(): ?int
    {
        $price = SubscriptionPriceTier::query()
            ->where('is_active', true)
            ->where('members', 1)
            ->value('price_paise');

        return $price !== null ? (int) $price : null;
    }

    public static function planDays(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_PLAN_DAYS);

        return is_numeric($raw) && (int) $raw >= 1 ? (int) $raw : 30;
    }

    public static function deliveryChargeEnabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_DELIVERY_CHARGE_ENABLED) === '1';
    }

    public static function deliveryChargeAmountPaise(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_DELIVERY_CHARGE_AMOUNT_PAISE);

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    /**
     * ISO-8601 weekday number (1 = Monday ... 7 = Sunday).
     */
    public static function weekStartDay(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_WEEK_START_DAY);
        $day = is_numeric($raw) ? (int) $raw : 1;

        return ($day >= 1 && $day <= 7) ? $day : 1;
    }

    /**
     * Optional HH:MM cutoff in Asia/Kolkata for starting tomorrow. Null means no cutoff.
     */
    public static function sameDayCutoffTime(): ?string
    {
        $raw = trim((string) (app(SettingValueStore::class)->get(self::KEY_SAME_DAY_CUTOFF_TIME) ?? ''));

        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $raw) === 1 ? $raw : null;
    }

    /**
     * HH:MM cutoff in Asia/Kolkata for pause / early-resume notice for tomorrow. Defaults to 20:00.
     */
    public static function noticeCutoffTime(): string
    {
        $raw = trim((string) (app(SettingValueStore::class)->get(self::KEY_NOTICE_CUTOFF_TIME) ?? ''));

        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $raw) === 1 ? $raw : '20:00';
    }

    /**
     * Optional maximum pause days. Null means unlimited.
     */
    public static function maxPauseDays(): ?int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_MAX_PAUSE_DAYS);

        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $days = is_numeric($raw) ? (int) $raw : 0;

        return $days >= 1 ? $days : null;
    }

    public static function autoAssignStore(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_AUTO_ASSIGN_STORE) !== '0';
    }

    /**
     * @return array{
     *     enabled: bool,
     *     plan_days: int,
     *     delivery_charge_enabled: bool,
     *     delivery_charge_amount_paise: int,
     *     week_start_day: int,
     *     same_day_cutoff_time: ?string,
     *     notice_cutoff_time: string,
     *     max_pause_days: ?int,
     *     auto_assign_store: bool,
     * }
     */
    public function current(): array
    {
        return [
            'enabled' => self::enabled(),
            'plan_days' => self::planDays(),
            'delivery_charge_enabled' => self::deliveryChargeEnabled(),
            'delivery_charge_amount_paise' => self::deliveryChargeAmountPaise(),
            'week_start_day' => self::weekStartDay(),
            'same_day_cutoff_time' => self::sameDayCutoffTime(),
            'notice_cutoff_time' => self::noticeCutoffTime(),
            'max_pause_days' => self::maxPauseDays(),
            'auto_assign_store' => self::autoAssignStore(),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function update(User $actor, array $values): array
    {
        if (! $actor->can('subscriptions.manage')) {
            abort(403);
        }

        $previous = $this->current();

        $enabled = (bool) ($values['enabled'] ?? $previous['enabled']);
        $planDays = (int) ($values['plan_days'] ?? $previous['plan_days']);
        $deliveryChargeEnabled = (bool) ($values['delivery_charge_enabled'] ?? $previous['delivery_charge_enabled']);
        $deliveryChargeAmountPaise = (int) ($values['delivery_charge_amount_paise'] ?? $previous['delivery_charge_amount_paise']);
        $weekStartDay = (int) ($values['week_start_day'] ?? $previous['week_start_day']);
        $sameDayCutoffTime = isset($values['same_day_cutoff_time']) ? trim((string) $values['same_day_cutoff_time']) : ($previous['same_day_cutoff_time'] ?? '');
        $noticeCutoffTime = isset($values['notice_cutoff_time']) ? trim((string) $values['notice_cutoff_time']) : $previous['notice_cutoff_time'];
        $maxPauseDaysRaw = array_key_exists('max_pause_days', $values) ? $values['max_pause_days'] : $previous['max_pause_days'];
        $maxPauseDays = ($maxPauseDaysRaw === null || trim((string) $maxPauseDaysRaw) === '') ? null : (int) $maxPauseDaysRaw;
        $autoAssignStore = (bool) ($values['auto_assign_store'] ?? $previous['auto_assign_store']);

        $errors = [];
        if ($planDays < 1 || $planDays > 365) {
            $errors['plan_days'] = 'Plan days must be between 1 and 365.';
        }
        if ($deliveryChargeAmountPaise < 0) {
            $errors['delivery_charge_amount_paise'] = 'Delivery charge cannot be negative.';
        }
        if ($weekStartDay < 1 || $weekStartDay > 7) {
            $errors['week_start_day'] = 'Week start day must be between Monday (1) and Sunday (7).';
        }
        if ($sameDayCutoffTime !== '' && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $sameDayCutoffTime) !== 1) {
            $errors['same_day_cutoff_time'] = 'Same-day cut-off time must be in HH:MM format.';
        }
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $noticeCutoffTime) !== 1) {
            $errors['notice_cutoff_time'] = 'Notice cut-off time must be in HH:MM format.';
        }
        if ($maxPauseDays !== null && ($maxPauseDays < 1 || $maxPauseDays > 365)) {
            $errors['max_pause_days'] = 'Max pause days must be between 1 and 365, or blank for unlimited.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $next = [
            self::KEY_ENABLED => $enabled ? '1' : '0',
            self::KEY_PLAN_DAYS => (string) $planDays,
            self::KEY_DELIVERY_CHARGE_ENABLED => $deliveryChargeEnabled ? '1' : '0',
            self::KEY_DELIVERY_CHARGE_AMOUNT_PAISE => (string) $deliveryChargeAmountPaise,
            self::KEY_WEEK_START_DAY => (string) $weekStartDay,
            self::KEY_SAME_DAY_CUTOFF_TIME => $sameDayCutoffTime,
            self::KEY_NOTICE_CUTOFF_TIME => $noticeCutoffTime,
            self::KEY_MAX_PAUSE_DAYS => $maxPauseDays === null ? '' : (string) $maxPauseDays,
            self::KEY_AUTO_ASSIGN_STORE => $autoAssignStore ? '1' : '0',
        ];

        DB::transaction(function () use ($actor, $next): void {
            foreach ($next as $key => $value) {
                $this->write($actor, $key, $value);
            }
        }, 5);

        $current = $this->current();
        $changesBefore = [];
        $changesAfter = [];

        foreach ($current as $field => $value) {
            if ($previous[$field] !== $value) {
                $changesBefore[$field] = $previous[$field];
                $changesAfter[$field] = $value;
            }
        }

        if ($changesAfter !== []) {
            app(AuditLogger::class)->log(
                action: 'settings.subscription_updated',
                targetLabel: 'subscription.settings',
                previousState: $changesBefore,
                newState: $changesAfter,
            );
        }

        return $current;
    }

    private function write(User $actor, string $key, string $value): void
    {
        $row = SystemSetting::query()->firstOrNew(['key' => $key]);
        $row->value = $value;
        $row->updated_by = $actor->id;
        $row->save();
    }
}
