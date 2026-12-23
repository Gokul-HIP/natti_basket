<?php

namespace Database\Factories;

use App\Enums\ReferralStatus;
use App\Models\Referral;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Referral>
 */
class ReferralFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'referrer_id' => User::factory(),
            'referred_user_id' => User::factory(),
            'code_used' => ReferralService::generateCodeString(),
            'status' => ReferralStatus::Pending,
            'referrer_reward_paise' => 0,
            'referred_reward_paise' => 0,
        ];
    }

    public function rewarded(int $referrerRewardPaise = 5000, int $referredRewardPaise = 0): static
    {
        return $this->state(fn (): array => [
            'status' => ReferralStatus::Rewarded,
            'referrer_reward_paise' => $referrerRewardPaise,
            'referred_reward_paise' => $referredRewardPaise,
            'qualified_at' => now(),
            'rewarded_at' => now(),
        ]);
    }
}
