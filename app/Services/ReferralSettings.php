<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place that answers "is the referral program on, and what does it pay". Reads go through the
 * per-request {@see SettingValueStore}; every change is written to the audit log with the old and new value.
 */
class ReferralSettings
{
    public const KEY_ENABLED = 'referral.enabled';

    public const KEY_REFERRER_REWARD_PAISE = 'referral.referrer_reward_paise';

    public const KEY_REFERRED_REWARD_PAISE = 'referral.referred_reward_paise';

    public const KEY_MIN_FIRST_ORDER_PAISE = 'referral.min_first_order_paise';

    public const KEY_MAX_REWARDS_PER_REFERRER = 'referral.max_rewards_per_referrer';

    public const KEY_SHARE_MESSAGE = 'referral.share_message';

    public const DEFAULT_REFERRER_REWARD_PAISE = 5000;

    public const MAX_AMOUNT_PAISE = 100000000;

    public const SHARE_MESSAGE_MAX_LENGTH = 500;

    /**
     * The program is off until an admin explicitly switches it on.
     */
    public static function enabled(): bool
    {
        return app(SettingValueStore::class)->get(self::KEY_ENABLED) === '1';
    }

    public static function referrerRewardPaise(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_REFERRER_REWARD_PAISE);

        return is_numeric($raw) ? max(0, (int) $raw) : self::DEFAULT_REFERRER_REWARD_PAISE;
    }

    public static function referredRewardPaise(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_REFERRED_REWARD_PAISE);

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    /**
     * Items total (after discounts, without delivery) the friend's first order needs. 0 means no minimum.
     */
    public static function minimumFirstOrderPaise(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_MIN_FIRST_ORDER_PAISE);

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    /**
     * Most rewarded referrals one customer can earn. 0 means unlimited.
     */
    public static function maxRewardsPerReferrer(): int
    {
        $raw = app(SettingValueStore::class)->get(self::KEY_MAX_REWARDS_PER_REFERRER);

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    /**
     * The admin-edited WhatsApp message template, or an empty string for the built-in default.
     */
    public static function shareMessageTemplate(): string
    {
        return trim((string) app(SettingValueStore::class)->get(self::KEY_SHARE_MESSAGE));
    }

    /**
     * @return array{enabled: bool, referrer_reward_paise: int, referred_reward_paise: int, min_first_order_paise: int, max_rewards_per_referrer: int, share_message: string}
     */
    public function current(): array
    {
        return [
            'enabled' => self::enabled(),
            'referrer_reward_paise' => self::referrerRewardPaise(),
            'referred_reward_paise' => self::referredRewardPaise(),
            'min_first_order_paise' => self::minimumFirstOrderPaise(),
            'max_rewards_per_referrer' => self::maxRewardsPerReferrer(),
            'share_message' => self::shareMessageTemplate(),
        ];
    }

    /**
     * Save every referral setting together. Each changed value is audited with its old and new value.
     *
     * @param  array{enabled: bool, referrer_reward_paise: int, referred_reward_paise: int, min_first_order_paise: int, max_rewards_per_referrer: int, share_message: string}  $values
     * @return array{enabled: bool, referrer_reward_paise: int, referred_reward_paise: int, min_first_order_paise: int, max_rewards_per_referrer: int, share_message: string}
     *
     * @throws ValidationException
     */
    public function update(User $actor, array $values): array
    {
        if (! $actor->can('referral.manage')) {
            abort(403);
        }

        $this->assertValid($values);

        $previous = $this->current();
        $next = [
            'enabled' => (bool) $values['enabled'],
            'referrer_reward_paise' => (int) $values['referrer_reward_paise'],
            'referred_reward_paise' => (int) $values['referred_reward_paise'],
            'min_first_order_paise' => (int) $values['min_first_order_paise'],
            'max_rewards_per_referrer' => (int) $values['max_rewards_per_referrer'],
            'share_message' => trim((string) $values['share_message']),
        ];

        $keys = [
            'enabled' => self::KEY_ENABLED,
            'referrer_reward_paise' => self::KEY_REFERRER_REWARD_PAISE,
            'referred_reward_paise' => self::KEY_REFERRED_REWARD_PAISE,
            'min_first_order_paise' => self::KEY_MIN_FIRST_ORDER_PAISE,
            'max_rewards_per_referrer' => self::KEY_MAX_REWARDS_PER_REFERRER,
            'share_message' => self::KEY_SHARE_MESSAGE,
        ];

        DB::transaction(function () use ($actor, $keys, $next): void {
            foreach ($keys as $field => $key) {
                $value = is_bool($next[$field]) ? ($next[$field] ? '1' : '0') : (string) $next[$field];
                $this->write($actor, $key, $value);
            }
        }, 5);

        $auditLogger = app(AuditLogger::class);

        foreach ($keys as $field => $key) {
            if ($previous[$field] === $next[$field]) {
                continue;
            }

            $action = $field === 'enabled'
                ? ($next['enabled'] ? 'settings.referral_enabled' : 'settings.referral_disabled')
                : 'settings.referral_'.$field.'_updated';

            $auditLogger->log(
                action: $action,
                targetLabel: $key,
                previousState: [$field => $previous[$field]],
                newState: [$field => $next[$field]],
            );
        }

        return $this->current();
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    private function assertValid(array $values): void
    {
        $errors = [];

        $amountFields = [
            'referrer_reward_paise' => ['referrerRewardRupees', 'The referrer reward'],
            'referred_reward_paise' => ['referredRewardRupees', 'The friend reward'],
            'min_first_order_paise' => ['minFirstOrderRupees', 'The minimum first order amount'],
        ];

        foreach ($amountFields as $field => [$errorKey, $label]) {
            $amount = (int) ($values[$field] ?? 0);
            if ($amount < 0) {
                $errors[$errorKey] = $label.' cannot be negative.';
            } elseif ($amount > self::MAX_AMOUNT_PAISE) {
                $errors[$errorKey] = $label.' is too large.';
            }
        }

        $cap = (int) ($values['max_rewards_per_referrer'] ?? 0);
        if ($cap < 0 || $cap > 100000) {
            $errors['maxRewardsPerReferrer'] = 'The cap must be between 0 (unlimited) and 100000.';
        }

        if (mb_strlen((string) ($values['share_message'] ?? '')) > self::SHARE_MESSAGE_MAX_LENGTH) {
            $errors['shareMessage'] = 'The share message can be at most '.self::SHARE_MESSAGE_MAX_LENGTH.' characters.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function write(User $actor, string $key, string $value): void
    {
        $row = SystemSetting::query()->firstOrNew(['key' => $key]);
        $row->value = $value;
        $row->updated_by = $actor->id;
        $row->save();
    }
}
