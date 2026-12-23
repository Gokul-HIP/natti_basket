<?php

namespace App\Livewire\Webview\Concerns;

use App\Http\Controllers\WhatsappOrderLinkController;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Services\CartService;
use App\Services\StorefrontCartPromotionService;
use App\Services\WhatsappOrderLinkService;
use App\Support\ServiceabilityQuery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

trait InteractsWithWebview
{
    public function bootInteractsWithWebview(): void
    {
        $this->webviewUser();
    }

    protected function webviewUser(): User
    {
        $user = Auth::guard(WhatsappOrderLinkController::GUARD)->user();

        if (! $user instanceof User) {
            abort(401);
        }

        if (! $user->canAuthenticate() || $user->customerProfile === null) {
            abort(403);
        }

        return $user;
    }

    /**
     * @return Collection<int, CustomerAddress>
     */
    protected function activeCustomerAddresses(User $user): Collection
    {
        $profileId = $user->customerProfile?->id;

        if ($profileId === null) {
            return collect();
        }

        return CustomerAddress::query()
            ->where('customer_profile_id', $profileId)
            ->where('is_active', true)
            ->with(['serviceArea.area.city'])
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, CustomerAddress>|null  $addresses  Already loaded active addresses, to avoid reloading them.
     */
    protected function resolveSelectedAddress(User $user, ?int $preferredId = null, ?Collection $addresses = null): ?CustomerAddress
    {
        $addresses ??= $this->activeCustomerAddresses($user);

        if ($addresses->isEmpty()) {
            session()->forget(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY);

            return null;
        }

        $wantedId = $preferredId !== null && $preferredId > 0
            ? $preferredId
            : (int) session(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, 0);

        $selected = $wantedId > 0
            ? $addresses->firstWhere('id', $wantedId)
            : null;

        $selected ??= $addresses->firstWhere('is_default', true) ?? $addresses->first();

        if ($selected !== null) {
            session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, $selected->id);
        }

        return $selected;
    }

    /**
     * Unified server-computed basket and checkout totals in integer paise so
     * Shop's sticky bottom bar, Cart, and Checkout always agree.
     *
     * @return array{
     *     summary: array<string, mixed>,
     *     has_lines: bool,
     *     total_quantity: int,
     *     merchandise_subtotal_paise: int,
     *     deal_discount_paise: int,
     *     coupon_discount_paise: int,
     *     applied_coupon_code: string,
     *     applied_coupon_title: string,
     *     coupon_application_message: string,
     *     coupon_removed_message: string,
     *     available_automatic_offers: list<array{code: string, title: string, description: ?string, benefit_paise: int, application_mode: string, is_eligible: bool, ineligible_label: ?string, ineligible_message: ?string}>,
     *     merchandise_net_paise: int,
     *     delivery: array{amount_paise: ?int, is_free: bool, is_configured: bool, source: string, label: string},
     *     delivery_paise: int,
     *     grand_total_paise: int,
     *     minimum_order_value_paise: int,
     *     below_minimum: bool,
     *     remaining_to_minimum_paise: int,
     *     selected_address: ?CustomerAddress
     * }
     */
    protected function computeWebviewTotals(
        User $user,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        ?CustomerAddress $selectedAddress = null,
    ): array {
        $selectedAddress ??= $this->resolveSelectedAddress($user);

        $serviceArea = $selectedAddress?->serviceArea;
        $summary = $carts->summarizeForUser($user, $serviceArea);
        $delivery = $serviceArea !== null
            ? ServiceabilityQuery::resolveDeliveryCharge($serviceArea)
            : [
                'amount_paise' => null,
                'is_free' => false,
                'is_configured' => false,
                'source' => 'No Address',
                'label' => 'Add a delivery address',
            ];

        $storedCoupon = $promotions->storefrontCouponsEnabled()
            ? $promotions->normalizeEnteredCode((string) session(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY, ''))
            : null;

        $couponRemovedMessage = '';

        // An applied coupon that stopped being valid (limit reached, expired, cart changed) is dropped here,
        // with the reason, using the same check the pay-time server validation uses.
        if ($storedCoupon !== null) {
            $couponCheck = $promotions->validateCouponForUser($user, $storedCoupon);

            if (! $couponCheck['ok']) {
                $couponRemovedMessage = (string) $couponCheck['message'];
                session()->forget(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY);
                session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_NOTICE_KEY, $couponRemovedMessage);
                $storedCoupon = null;
            }
        }

        $promo = $promotions->priceForUser($user, $storedCoupon);
        $appliedCouponCode = '';

        if ($storedCoupon !== null) {
            if (($promo['coupon'] ?? null) !== null && (int) ($promo['coupon_discount_paise'] ?? 0) > 0) {
                $appliedCouponCode = (string) $promo['coupon']->code;
            } else {
                session()->forget(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY);
                $promo = $promotions->priceForUser($user, null);
            }
        }

        $hasLines = ($summary['lines'] ?? []) !== [] || ($summary['basket_lines'] ?? []) !== [];
        $hasUnavailable = (bool) ($summary['has_unavailable'] ?? false);

        if (! $hasUnavailable) {
            $merchandiseSubtotalPaise = (int) $promo['merchandise_subtotal_paise'];
            $dealDiscountPaise = (int) $promo['deal_discount_paise'];
            $couponDiscountPaise = (int) $promo['coupon_discount_paise'];
            $merchandiseNetPaise = (int) $promo['merchandise_net_paise'];
            $minimumPaise = (int) $promo['minimum_order_value_paise'];
            $belowMinimum = ! $hasLines || (bool) $promo['below_minimum'];
            $remainingPaise = $hasLines ? (int) $promo['remaining_to_minimum_paise'] : $minimumPaise;
        } else {
            $merchandiseSubtotalPaise = (int) $summary['purchasable_subtotal_paise'];
            $dealDiscountPaise = 0;
            $couponDiscountPaise = min($merchandiseSubtotalPaise, (int) $promo['coupon_discount_paise']);
            $merchandiseNetPaise = max(0, $merchandiseSubtotalPaise - $couponDiscountPaise);
            $minimumPaise = (int) $summary['minimum_order_value_paise'];
            $belowMinimum = ! $hasLines || $merchandiseNetPaise < $minimumPaise;
            $remainingPaise = $hasLines ? max(0, $minimumPaise - $merchandiseNetPaise) : $minimumPaise;
        }

        $deliveryPaise = ($delivery['is_configured'] && $delivery['amount_paise'] !== null)
            ? max(0, (int) $delivery['amount_paise'])
            : 0;

        $grandTotalPaise = $hasLines ? ($merchandiseNetPaise + $deliveryPaise) : 0;

        return [
            'summary' => $summary,
            'has_lines' => $hasLines,
            'total_quantity' => (int) ($summary['total_quantity'] ?? 0),
            'merchandise_subtotal_paise' => $merchandiseSubtotalPaise,
            'deal_discount_paise' => $dealDiscountPaise,
            'coupon_discount_paise' => $couponDiscountPaise,
            'applied_coupon_code' => $appliedCouponCode,
            'applied_coupon_title' => $appliedCouponCode !== '' ? (string) ($promo['coupon']->title ?: $promo['coupon']->code) : '',
            'coupon_application_message' => (string) ($promo['application_message'] ?? ''),
            'coupon_removed_message' => $couponRemovedMessage,
            'available_automatic_offers' => $promotions->storefrontCouponsEnabled()
                ? array_values($promo['available_automatic_offers'] ?? [])
                : [],
            'merchandise_net_paise' => $merchandiseNetPaise,
            'delivery' => $delivery,
            'delivery_paise' => $deliveryPaise,
            'grand_total_paise' => $grandTotalPaise,
            'minimum_order_value_paise' => $minimumPaise,
            'below_minimum' => $belowMinimum,
            'remaining_to_minimum_paise' => $remainingPaise,
            'selected_address' => $selectedAddress,
        ];
    }

    public static function formatPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $abs = abs($paise);

        if ($abs % 100 === 0) {
            return $sign.'₹'.number_format(intdiv($abs, 100), 0);
        }

        return $sign.'₹'.number_format($abs / 100, 2);
    }
}
