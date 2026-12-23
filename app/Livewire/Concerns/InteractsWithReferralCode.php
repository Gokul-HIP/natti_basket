<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use App\Services\ReferralService;
use App\Services\ReferralSettings;

/**
 * The optional "Referral code" box at checkout, shared by the storefront and the /w webview. The component says
 * who the customer is ({@see self::referralCustomer()}); every rule is enforced by {@see ReferralService::attach()}.
 */
trait InteractsWithReferralCode
{
    public string $referralCodeInput = '';

    public string $referralMessage = '';

    abstract protected function referralCustomer(): ?User;

    /**
     * Pre-fill the box with the code remembered from a share link.
     */
    public function mountInteractsWithReferralCode(): void
    {
        if (ReferralSettings::enabled()) {
            $this->referralCodeInput = (string) app(ReferralService::class)->rememberedCode();
        }
    }

    public function applyReferralCode(ReferralService $referrals): void
    {
        $user = $this->referralCustomer();

        if ($user === null) {
            return;
        }

        $this->referralCodeInput = ReferralService::normalizeCode($this->referralCodeInput);

        if ($this->referralCodeInput === '') {
            $this->referralMessage = 'Enter a referral code first.';

            return;
        }

        $result = $referrals->attach($user, $this->referralCodeInput, 'checkout');

        $this->referralMessage = $result['ok'] ? '' : $result['message'];

        if ($result['ok']) {
            $this->referralCodeInput = '';
        }
    }

    /**
     * @return array{state: string, code: string, prefill: string, friend_reward_paise: int}
     */
    protected function referralCheckoutState(): array
    {
        return app(ReferralService::class)->checkoutStateFor($this->referralCustomer());
    }
}
