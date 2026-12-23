<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place that answers "is cashback on, and what does an order need to earn it". Every customer-facing
 * cashback surface and the order snapshot read the switch through {@see CashbackSettings::enabled()}.
 */
class CashbackSettings
{
    public const KEY_ENABLED = 'cashback.enabled';

    public const KEY_MIN_ORDER_PAISE = 'cashback.min_order_paise';

    /**
     * Cashback is on unless an admin explicitly switched it off. Read once per request, never cached across requests.
     */
    public static function enabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_ENABLED) !== '0';
    }

    /**
     * Items total (after discounts, without delivery) an order needs to earn cashback. 0 means no minimum.
     */
    public static function minimumOrderPaise(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_MIN_ORDER_PAISE);

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    /**
     * @return array{enabled: bool, minimum_order_paise: int}
     */
    public function current(): array
    {
        return [
            'enabled' => self::enabled(),
            'minimum_order_paise' => self::minimumOrderPaise(),
        ];
    }

    /**
     * Save the switch and the minimum together. Each change is written to the audit log with the old and new value.
     *
     * @return array{enabled: bool, minimum_order_paise: int}
     *
     * @throws ValidationException
     */
    public function update(User $actor, bool $enabled, int $minimumOrderPaise): array
    {
        if (! $actor->can('cashback.manage')) {
            abort(403);
        }

        if ($minimumOrderPaise < 0) {
            throw ValidationException::withMessages([
                'minimum_order_rupees' => 'The minimum order amount cannot be negative.',
            ]);
        }

        $previous = $this->current();

        DB::transaction(function () use ($actor, $enabled, $minimumOrderPaise): void {
            $this->write($actor, self::KEY_ENABLED, $enabled ? '1' : '0');
            $this->write($actor, self::KEY_MIN_ORDER_PAISE, (string) $minimumOrderPaise);
        }, 5);

        $auditLogger = app(AuditLogger::class);

        if ($previous['enabled'] !== $enabled) {
            $auditLogger->log(
                action: $enabled ? 'settings.cashback_enabled' : 'settings.cashback_disabled',
                targetLabel: self::KEY_ENABLED,
                previousState: ['enabled' => $previous['enabled']],
                newState: ['enabled' => $enabled],
            );
        }

        if ($previous['minimum_order_paise'] !== $minimumOrderPaise) {
            $auditLogger->log(
                action: 'settings.cashback_min_order_updated',
                targetLabel: self::KEY_MIN_ORDER_PAISE,
                previousState: ['minimum_order_paise' => $previous['minimum_order_paise']],
                newState: ['minimum_order_paise' => $minimumOrderPaise],
            );
        }

        return $this->current();
    }

    private function write(User $actor, string $key, string $value): void
    {
        $row = SystemSetting::query()->firstOrNew(['key' => $key]);
        $row->value = $value;
        $row->updated_by = $actor->id;
        $row->save();
    }
}
