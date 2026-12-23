<?php

namespace App\Services;

use App\Models\User;

/**
 * How much of an order the customer's wallet may pay. One place for the storefront and the /w webview checkouts,
 * the payment-start validation and the locked finalize, so the browser never decides the wallet amount.
 *
 * Rule: at least the minimum order value must be paid online, so the wallet can cover at most
 * max(0, payable total - minimum order value). A minimum of 0 means the wallet may pay the whole order. The
 * gateway's own minimum charge still applies on top.
 */
class WalletCheckoutPolicy
{
    public const STATE_EMPTY = 'empty';

    public const STATE_TOO_SMALL = 'too_small';

    public const STATE_CAPPED = 'capped';

    public const STATE_AVAILABLE = 'available';

    public function __construct(
        private readonly WalletService $wallets,
        private readonly SystemSettingService $settings,
    ) {}

    /**
     * The most the wallet may pay on an order whose payable total (after discounts, with delivery) is this amount.
     */
    public function maxUsablePaise(int $payablePaise): int
    {
        if ($payablePaise <= 0) {
            return 0;
        }

        $minimum = $this->settings->minimumOrderValuePaise();

        return $minimum <= 0 ? $payablePaise : max(0, $payablePaise - $minimum);
    }

    /**
     * The wallet amount applied to an order right now: the balance, limited by the cap and by the gateway minimum
     * charge (the wallet gives up the difference when the remainder would be a sub-rupee sliver).
     */
    public function shareFor(User $customer, bool $useWallet, int $payablePaise): int
    {
        if (! $useWallet || $payablePaise <= 0) {
            return 0;
        }

        return $this->usableFor($this->wallets->balancePaise($customer), $payablePaise);
    }

    /**
     * What the checkout screens show for the wallet row.
     *
     * @return array{
     *     state: string,
     *     balance_paise: int,
     *     minimum_order_paise: int,
     *     cap_paise: int,
     *     usable_paise: int,
     *     applied_paise: int,
     *     payable_after_wallet_paise: int
     * }
     */
    public function summaryFor(User $customer, bool $useWallet, int $payablePaise): array
    {
        $balance = $this->wallets->balancePaise($customer);
        $cap = $this->maxUsablePaise($payablePaise);
        $usable = $this->usableFor($balance, $payablePaise);
        $applied = $useWallet ? $usable : 0;

        $state = match (true) {
            $balance <= 0 => self::STATE_EMPTY,
            $usable <= 0 => self::STATE_TOO_SMALL,
            $balance > $cap && $cap < $payablePaise => self::STATE_CAPPED,
            default => self::STATE_AVAILABLE,
        };

        return [
            'state' => $state,
            'balance_paise' => $balance,
            'minimum_order_paise' => $this->settings->minimumOrderValuePaise(),
            'cap_paise' => $cap,
            'usable_paise' => $usable,
            'applied_paise' => $applied,
            'payable_after_wallet_paise' => max(0, $payablePaise - $applied),
        ];
    }

    private function usableFor(int $balancePaise, int $payablePaise): int
    {
        if ($payablePaise <= 0 || $balancePaise <= 0) {
            return 0;
        }

        $share = min($balancePaise, $this->maxUsablePaise($payablePaise));
        $remainder = $payablePaise - $share;
        if ($share > 0 && $remainder > 0 && $remainder < CheckoutPaymentAttemptService::MINIMUM_GATEWAY_CHARGE_PAISE) {
            $share = max(0, $payablePaise - CheckoutPaymentAttemptService::MINIMUM_GATEWAY_CHARGE_PAISE);
        }

        return $share;
    }
}
