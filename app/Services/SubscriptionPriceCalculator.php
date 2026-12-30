<?php

namespace App\Services;

use App\Models\SubscriptionPriceTier;
use Illuminate\Validation\ValidationException;

/**
 * Calculates subscription pricing in paise from active price tiers and delivery charge settings.
 */
class SubscriptionPriceCalculator
{
    /**
     * @return array{
     *     members: int,
     *     plan_days: int,
     *     price_amount_paise: int,
     *     delivery_charge_enabled: bool,
     *     delivery_charge_amount_paise: int,
     *     total_amount_paise: int,
     *     tier_members_used: int,
     *     extra_members: int,
     * }
     *
     * @throws ValidationException
     */
    public function quote(int $members): array
    {
        if ($members < 1) {
            throw ValidationException::withMessages([
                'members' => 'Member count must be at least 1.',
            ]);
        }

        $tiers = SubscriptionPriceTier::query()
            ->where('is_active', true)
            ->orderBy('members')
            ->get()
            ->keyBy('members');

        /** @var SubscriptionPriceTier|null $singleTier */
        $singleTier = $tiers->get(1);

        if ($tiers->has($members)) {
            /** @var SubscriptionPriceTier $exactTier */
            $exactTier = $tiers->get($members);
            $pricePaise = (int) $exactTier->price_paise;
            $tierUsed = $members;
            $extraMembers = 0;
        } else {
            if (! $singleTier) {
                throw ValidationException::withMessages([
                    'members' => 'Pricing for 1 member is required to calculate this member count.',
                ]);
            }

            /** @var SubscriptionPriceTier|null $baseTier */
            $baseTier = $tiers->filter(fn (SubscriptionPriceTier $tier): bool => $tier->members < $members)->last();

            if (! $baseTier) {
                throw ValidationException::withMessages([
                    'members' => 'No active price tier is configured for this member count.',
                ]);
            }

            $extraMembers = $members - $baseTier->members;
            $tierUsed = $baseTier->members;
            $pricePaise = (int) $baseTier->price_paise + ($extraMembers * (int) $singleTier->price_paise);
        }

        $deliveryChargeEnabled = SubscriptionSettings::deliveryChargeEnabled();
        $deliveryChargePaise = $deliveryChargeEnabled ? SubscriptionSettings::deliveryChargeAmountPaise() : 0;

        return [
            'members' => $members,
            'plan_days' => SubscriptionSettings::planDays(),
            'price_amount_paise' => $pricePaise,
            'delivery_charge_enabled' => $deliveryChargeEnabled,
            'delivery_charge_amount_paise' => $deliveryChargePaise,
            'total_amount_paise' => $pricePaise + $deliveryChargePaise,
            'tier_members_used' => $tierUsed,
            'extra_members' => $extraMembers,
        ];
    }
}
