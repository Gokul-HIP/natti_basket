<?php

namespace App\Services;

use App\Enums\CouponApplicationMode;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\Coupon;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class StorefrontCartPromotionService
{
    public function __construct(
        private readonly CartPricingService $cartPricing,
        private readonly CouponAdminService $couponAdmin,
        private readonly CouponDiscountCalculator $discountCalculator,
        private readonly SystemSettingService $settings,
        private readonly CartService $carts,
        private readonly DealCampaignService $deals,
        private readonly CouponRedemptionService $couponRedemptions,
    ) {}

    public function storefrontCouponsEnabled(): bool
    {
        return $this->couponAdmin->storefrontCouponsEnabled();
    }

    /**
     * @deprecated Use storefrontCouponsEnabled()
     */
    public function allowManualCouponEntry(): bool
    {
        return $this->storefrontCouponsEnabled();
    }

    /**
     * Price the customer's uncommitted storefront cart with Phase 10 coupon selection.
     *
     * Coupons apply only when storefront coupons are enabled AND the customer has
     * explicitly selected a coupon code (manual Apply or automatic Use).
     *
     * @return array{
     *     merchandise_subtotal_paise: int,
     *     package_subtotal_paise: int,
     *     basket_subtotal_paise: int,
     *     coupon: ?Coupon,
     *     coupon_calculation: ?array<string, mixed>,
     *     main_coupon_discount_paise: int,
     *     alternative_coupon_discount_paise: int,
     *     coupon_discount_paise: int,
     *     deal_discount_paise: int,
     *     discount_paise: int,
     *     merchandise_net_paise: int,
     *     promotion_snapshot: array<string, mixed>,
     *     selection_explanation: mixed,
     *     package_discounts: array<int, array{main_coupon_discount_paise: int, alternative_coupon_discount_paise: int}>,
     *     entered_coupon_code: ?string,
     *     entered_coupon_applied: bool,
     *     storefront_coupons_enabled: bool,
     *     manual_entry_allowed: bool,
     *     available_automatic_offers: list<array{code: string, title: string, description: ?string, benefit_paise: int, application_mode: string}>,
     *     minimum_order_value_paise: int,
     *     below_minimum: bool,
     *     remaining_to_minimum_paise: int
     * }
     */
    public function priceForUser(User $user, ?string $enteredCouponCode = null): array
    {
        $prepared = $this->prepareCartLines($user);
        $merchandiseSubtotal = $prepared['merchandise_subtotal_paise'];
        $normalizedCode = $this->normalizeEnteredCode($enteredCouponCode);
        $enabled = $this->storefrontCouponsEnabled();
        $minimum = $this->settings->minimumOrderValuePaise();

        if (! $enabled) {
            return $this->emptyPromotionResult(
                $prepared,
                $normalizedCode,
                storefrontEnabled: false,
                availableOffers: [],
                minimum: $minimum,
            );
        }

        $customer = $user->customerProfile;
        $availableOffers = $this->presentAutomaticOffers(
            $this->cartPricing->eligibleAutomaticOffersForPreparedLines($prepared['calc_lines']),
            $customer,
        );

        // Explicit selection required — never auto-apply an eligible automatic offer.
        if ($normalizedCode === null) {
            return $this->emptyPromotionResult(
                $prepared,
                null,
                storefrontEnabled: true,
                availableOffers: $availableOffers,
                minimum: $minimum,
            );
        }

        $priced = $this->cartPricing->selectCouponForPreparedLines(
            $prepared['calc_lines'],
            $normalizedCode,
            includeAutomaticCandidates: true,
            customerEligibility: $customer === null
                ? null
                : fn (Coupon $candidate): bool => $this->couponRedemptions->customerViolation($candidate, $customer) === null,
        );

        $packageDiscounts = $this->allocatePackageDiscounts(
            $prepared['aggregated'],
            $prepared['package_line_subtotals'],
            $priced['coupon_calculation'],
        );

        $couponDiscount = (int) $priced['coupon_discount_paise'];
        $dealDiscount = (int) $prepared['deal_discount_paise'];
        $merchandiseNet = max(0, $merchandiseSubtotal - $dealDiscount - $couponDiscount);
        $winner = $priced['coupon'];
        $calculation = $priced['coupon_calculation'];
        $enteredApplied = $winner !== null
            && strtoupper((string) $winner->code) === $normalizedCode;

        return [
            'merchandise_subtotal_paise' => $merchandiseSubtotal,
            'package_subtotal_paise' => $prepared['package_subtotal_paise'],
            'basket_subtotal_paise' => $prepared['basket_subtotal_paise'],
            'coupon' => $winner,
            'coupon_calculation' => $calculation,
            'main_coupon_discount_paise' => (int) $priced['main_coupon_discount_paise'],
            'alternative_coupon_discount_paise' => (int) $priced['alternative_coupon_discount_paise'],
            'coupon_discount_paise' => $couponDiscount,
            'deal_discount_paise' => $dealDiscount,
            'discount_paise' => $dealDiscount + $couponDiscount,
            'merchandise_net_paise' => $merchandiseNet,
            'promotion_snapshot' => $priced['promotion_snapshot'],
            'selection_explanation' => $priced['selection_explanation'],
            'package_discounts' => $packageDiscounts,
            'package_deals' => $prepared['package_deals'],
            'entered_coupon_code' => $normalizedCode,
            'entered_coupon_applied' => $enteredApplied,
            'storefront_coupons_enabled' => true,
            'manual_entry_allowed' => true,
            'available_automatic_offers' => $availableOffers,
            'applied_rate_mode' => $calculation['applied_rate_mode'] ?? null,
            'applied_rate_bps' => $calculation['applied_rate_bps'] ?? null,
            'is_mixed_cart' => (bool) ($calculation['is_mixed_cart'] ?? false),
            'application_message' => $this->applicationMessage($winner, $calculation),
            'minimum_order_value_paise' => $minimum,
            'below_minimum' => $merchandiseNet < $minimum,
            'remaining_to_minimum_paise' => max(0, $minimum - $merchandiseNet),
        ];
    }

    /**
     * Explain why an entered coupon code did not produce a discount.
     */
    public function rejectionMessageForUser(User $user, string $code): string
    {
        $check = $this->validateCouponForUser($user, $code);

        return $check['ok'] ? 'This coupon is not valid for the current cart.' : (string) $check['message'];
    }

    /**
     * The one coupon validity check for a customer and their current cart, run before payment.
     *
     * It applies exactly what order creation applies: active flag and validity window, product/category
     * scope, minimum eligible order value and a positive discount (CouponDiscountCalculator), then the
     * customer rules enforced by CouponRedemptionService::reserve() (cooldown, global, per-customer and
     * daily limits). Used by the apply and Use actions, the totals recomputation and the pay-time check.
     *
     * @return array{ok: bool, code: ?string, message: ?string, coupon: ?Coupon}
     */
    public function validateCouponForUser(User $user, ?string $code): array
    {
        $normalized = $this->normalizeEnteredCode($code);
        if ($normalized === null) {
            return $this->couponCheckFailure('empty', 'Enter a coupon code to apply.');
        }

        $coupon = Coupon::query()
            ->with(['products', 'categories'])
            ->where('code', $normalized)
            ->first();

        if ($coupon === null) {
            return $this->couponCheckFailure('not_found', 'This coupon is not valid for the current cart.');
        }

        if (! $coupon->is_active || ! $coupon->isWindowOpen()) {
            return $this->couponCheckFailure(
                CouponRedemptionService::VIOLATION_NOT_AVAILABLE,
                'Coupon '.$coupon->code.' is no longer available.',
                $coupon,
            );
        }

        $prepared = $this->prepareCartLines($user);
        $calculation = $this->discountCalculator->calculate($coupon, $prepared['calc_lines']);

        if ((int) $calculation['eligible_subtotal_paise'] <= 0) {
            return $this->couponCheckFailure(
                'no_eligible_items',
                'This coupon needs eligible products in your cart. Add a qualifying product or category item to use it.',
                $coupon,
            );
        }

        if (! $calculation['passes_coupon_mov']) {
            return $this->couponCheckFailure(
                'below_minimum',
                'Your cart does not meet this coupon’s minimum eligible order value.',
                $coupon,
            );
        }

        if ((int) $calculation['total_discount_paise'] <= 0) {
            return $this->couponCheckFailure('not_valid', 'This coupon is not valid for the current cart.', $coupon);
        }

        $customer = $user->customerProfile;
        if ($customer !== null) {
            $eligibility = $this->couponRedemptions->customerEligibility($coupon, $customer);
            if (! $eligibility['ok']) {
                return $this->couponCheckFailure((string) $eligibility['code'], (string) $eligibility['message'], $coupon);
            }
        }

        return ['ok' => true, 'code' => null, 'message' => null, 'coupon' => $coupon];
    }

    /**
     * @return array{ok: bool, code: string, message: string, coupon: ?Coupon}
     */
    private function couponCheckFailure(string $code, string $message, ?Coupon $coupon = null): array
    {
        return ['ok' => false, 'code' => $code, 'message' => $message, 'coupon' => $coupon];
    }

    /**
     * @param  array<string, mixed>|null  $calculation
     */
    private function applicationMessage(?Coupon $coupon, ?array $calculation): ?string
    {
        if ($coupon === null || $calculation === null || (int) ($calculation['total_discount_paise'] ?? 0) <= 0) {
            return null;
        }

        $mode = $calculation['applied_rate_mode'] ?? null;
        $rateBps = (int) ($calculation['applied_rate_bps'] ?? 0);
        $rateLabel = $rateBps > 0 ? rtrim(rtrim(number_format($rateBps / 100, 2, '.', ''), '0'), '.') : null;

        if ($mode === CouponDiscountCalculator::RATE_MODE_ALTERNATE && $rateLabel !== null) {
            return 'Your cart contains eligible and other products. The alternate '.$rateLabel.'% coupon discount has been applied to your merchandise subtotal.';
        }

        if ($mode === CouponDiscountCalculator::RATE_MODE_NORMAL && $rateLabel !== null) {
            return 'Coupon applied — '.$rateLabel.'% discount on eligible products.';
        }

        return 'Coupon '.$coupon->code.' applied.';
    }

    /**
     * @throws ValidationException
     */
    public function assertStorefrontCouponsEnabled(): void
    {
        if (! $this->storefrontCouponsEnabled()) {
            throw ValidationException::withMessages([
                'coupon_code' => 'Coupons are currently unavailable on the storefront.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function assertManualEntryAllowedForNewCode(?string $previousCode, ?string $nextCode): void
    {
        $previous = $this->normalizeEnteredCode($previousCode);
        $next = $this->normalizeEnteredCode($nextCode);

        if ($next === null || $next === $previous) {
            return;
        }

        $this->assertStorefrontCouponsEnabled();
    }

    public function normalizeEnteredCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $normalized = strtoupper(trim($code));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @return array{
     *     merchandise_subtotal_paise: int,
     *     package_subtotal_paise: int,
     *     basket_subtotal_paise: int,
     *     calc_lines: list<array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal: bool}>,
     *     aggregated: array<int, array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal: bool, cart_item_ids: list<int>}>,
     *     package_line_subtotals: array<int, int>
     * }
     */
    private function prepareCartLines(User $user): array
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        $packageItems = $cart === null
            ? collect()
            : CartItem::query()
                ->where('cart_id', $cart->id)
                ->whereNull('committed_order_id')
                ->with(['product.category', 'package'])
                ->orderBy('id')
                ->get();

        $basketLines = $cart === null
            ? collect()
            : CartWeeklyBasketLine::query()
                ->where('cart_id', $cart->id)
                ->whereNull('committed_order_id')
                ->orderBy('id')
                ->get();

        $packageSubtotal = 0;
        $dealDiscountTotal = 0;
        $aggregated = [];
        $packageLineSubtotals = [];
        $packageDeals = [];
        $liveDeals = $this->deals->liveDealsForProducts(
            $packageItems->pluck('product')->filter()->values(),
        );

        foreach ($packageItems as $item) {
            $product = $item->product;
            $package = $item->package;
            if ($product === null || $package === null) {
                continue;
            }

            // Same pricing rule the cart and catalogue use, so the charged price cannot drift.
            $pricing = $this->carts->resolveLineUnitPricing($product, $package, $liveDeals);
            $quantity = (int) $item->quantity;
            $lineSubtotal = (int) $pricing['regular_unit_paise'] * $quantity;
            $lineDealDiscount = $pricing['deal_row'] !== null
                ? max(0, $lineSubtotal - ((int) $pricing['unit_paise'] * $quantity))
                : 0;

            $packageSubtotal += $lineSubtotal;
            $dealDiscountTotal += $lineDealDiscount;
            $packageLineSubtotals[(int) $item->id] = $lineSubtotal;

            if ($pricing['deal_row'] !== null) {
                $packageDeals[(int) $item->id] = [
                    'deal_campaign_product_id' => (int) $pricing['deal_row']->id,
                    'regular_unit_price_paise' => (int) $pricing['regular_unit_paise'],
                    'deal_unit_price_paise' => (int) $pricing['unit_paise'],
                    'deal_discount_paise' => $lineDealDiscount,
                ];

                // Deal status belongs to the selected package: a package already discounted by a
                // deal is excluded from coupons, but other packages of the same product are not.
                continue;
            }

            $productId = (int) $product->id;
            if (! isset($aggregated[$productId])) {
                $aggregated[$productId] = [
                    'product_id' => $productId,
                    'category_id' => (int) $product->category_id,
                    'regular_line_subtotal_paise' => 0,
                    'is_deal' => false,
                    'cart_item_ids' => [],
                ];
            }

            $aggregated[$productId]['regular_line_subtotal_paise'] += $lineSubtotal;
            $aggregated[$productId]['cart_item_ids'][] = (int) $item->id;
        }

        $basketSubtotal = 0;
        foreach ($basketLines as $line) {
            $basketSubtotal += (int) $line->selling_price_paise_snapshot * (int) $line->quantity;
        }

        return [
            'merchandise_subtotal_paise' => $packageSubtotal + $basketSubtotal,
            'package_subtotal_paise' => $packageSubtotal,
            'basket_subtotal_paise' => $basketSubtotal,
            'deal_discount_paise' => $dealDiscountTotal,
            'package_deals' => $packageDeals,
            'calc_lines' => array_values(array_map(
                static fn (array $row): array => [
                    'product_id' => $row['product_id'],
                    'category_id' => $row['category_id'],
                    'regular_line_subtotal_paise' => $row['regular_line_subtotal_paise'],
                    'is_deal' => $row['is_deal'],
                ],
                $aggregated,
            )),
            'aggregated' => $aggregated,
            'package_line_subtotals' => $packageLineSubtotals,
        ];
    }

    /**
     * @param  array{
     *     merchandise_subtotal_paise: int,
     *     package_subtotal_paise: int,
     *     basket_subtotal_paise: int,
     *     calc_lines: list<array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal: bool}>,
     *     aggregated: array<int, array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal: bool, cart_item_ids: list<int>}>,
     *     package_line_subtotals: array<int, int>
     * }  $prepared
     * @param  list<array{code: string, title: string, description: ?string, benefit_paise: int, application_mode: string}>  $availableOffers
     * @return array<string, mixed>
     */
    private function emptyPromotionResult(
        array $prepared,
        ?string $normalizedCode,
        bool $storefrontEnabled,
        array $availableOffers,
        int $minimum,
    ): array {
        $merchandiseSubtotal = $prepared['merchandise_subtotal_paise'];
        $dealDiscount = (int) $prepared['deal_discount_paise'];
        $merchandiseNet = max(0, $merchandiseSubtotal - $dealDiscount);
        $emptyDiscounts = [];
        foreach (array_keys($prepared['package_line_subtotals']) as $cartItemId) {
            $emptyDiscounts[$cartItemId] = [
                'main_coupon_discount_paise' => 0,
                'alternative_coupon_discount_paise' => 0,
            ];
        }

        return [
            'merchandise_subtotal_paise' => $merchandiseSubtotal,
            'package_subtotal_paise' => $prepared['package_subtotal_paise'],
            'basket_subtotal_paise' => $prepared['basket_subtotal_paise'],
            'coupon' => null,
            'coupon_calculation' => null,
            'main_coupon_discount_paise' => 0,
            'alternative_coupon_discount_paise' => 0,
            'coupon_discount_paise' => 0,
            'deal_discount_paise' => $dealDiscount,
            'discount_paise' => $dealDiscount,
            'merchandise_net_paise' => $merchandiseNet,
            'package_deals' => $prepared['package_deals'],
            'promotion_snapshot' => [
                'entered_coupon_code' => $normalizedCode,
                'selection' => ['reason' => $storefrontEnabled ? 'awaiting_explicit_selection' : 'storefront_coupons_disabled'],
                'candidates' => [],
                'channel' => 'storefront',
            ],
            'selection_explanation' => [
                'reason' => $storefrontEnabled ? 'awaiting_explicit_selection' : 'storefront_coupons_disabled',
            ],
            'package_discounts' => $emptyDiscounts,
            'entered_coupon_code' => $normalizedCode,
            'entered_coupon_applied' => false,
            'storefront_coupons_enabled' => $storefrontEnabled,
            'manual_entry_allowed' => $storefrontEnabled,
            'available_automatic_offers' => $availableOffers,
            'applied_rate_mode' => null,
            'applied_rate_bps' => null,
            'is_mixed_cart' => false,
            'application_message' => null,
            'minimum_order_value_paise' => $minimum,
            'below_minimum' => $merchandiseNet < $minimum,
            'remaining_to_minimum_paise' => max(0, $minimum - $merchandiseNet),
        ];
    }

    /**
     * @param  list<array{coupon: Coupon, benefit_paise: int}>  $offers
     * @return list<array{code: string, title: string, description: ?string, benefit_paise: int, application_mode: string}>
     */
    private function presentAutomaticOffers(array $offers, ?CustomerProfile $customer = null): array
    {
        $presented = [];
        foreach ($offers as $offer) {
            $coupon = $offer['coupon'];
            $mode = $coupon->application_mode instanceof CouponApplicationMode
                ? $coupon->application_mode->value
                : (string) $coupon->application_mode;

            $eligibility = $customer !== null
                ? $this->couponRedemptions->customerEligibility($coupon, $customer)
                : ['ok' => true, 'label' => null, 'message' => null];

            $presented[] = [
                'code' => (string) $coupon->code,
                'title' => (string) ($coupon->title ?: $coupon->code),
                'description' => $coupon->description !== null ? (string) $coupon->description : null,
                'benefit_paise' => (int) $offer['benefit_paise'],
                'application_mode' => $mode,
                'is_eligible' => (bool) $eligibility['ok'],
                'ineligible_label' => $eligibility['label'],
                'ineligible_message' => $eligibility['message'],
            ];
        }

        return $presented;
    }

    /**
     * @param  array<int, array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal: bool, cart_item_ids: list<int>}>  $aggregated
     * @param  array<int, int>  $packageLineSubtotals
     * @return array<int, array{main_coupon_discount_paise: int, alternative_coupon_discount_paise: int}>
     */
    private function allocatePackageDiscounts(array $aggregated, array $packageLineSubtotals, ?array $calculation): array
    {
        $result = [];
        foreach (array_keys($packageLineSubtotals) as $cartItemId) {
            $result[$cartItemId] = [
                'main_coupon_discount_paise' => 0,
                'alternative_coupon_discount_paise' => 0,
            ];
        }

        if ($calculation === null) {
            return $result;
        }

        $mainAlloc = $calculation['main_allocations'] ?? [];
        $altAlloc = $calculation['alternative_allocations'] ?? [];

        foreach ($aggregated as $productId => $row) {
            $this->splitDiscountAcrossLines(
                $row['cart_item_ids'],
                $packageLineSubtotals,
                (int) ($mainAlloc[$productId] ?? 0),
                'main_coupon_discount_paise',
                $result,
            );
            $this->splitDiscountAcrossLines(
                $row['cart_item_ids'],
                $packageLineSubtotals,
                (int) ($altAlloc[$productId] ?? 0),
                'alternative_coupon_discount_paise',
                $result,
            );
        }

        return $result;
    }

    /**
     * @param  list<int>  $cartItemIds
     * @param  array<int, int>  $packageLineSubtotals
     * @param  array<int, array{main_coupon_discount_paise: int, alternative_coupon_discount_paise: int}>  $result
     */
    private function splitDiscountAcrossLines(
        array $cartItemIds,
        array $packageLineSubtotals,
        int $totalDiscount,
        string $key,
        array &$result,
    ): void {
        if ($totalDiscount <= 0 || $cartItemIds === []) {
            return;
        }

        $weights = [];
        $weightSum = 0;
        foreach ($cartItemIds as $cartItemId) {
            $weight = max(0, (int) ($packageLineSubtotals[$cartItemId] ?? 0));
            $weights[$cartItemId] = $weight;
            $weightSum += $weight;
        }

        if ($weightSum <= 0) {
            $share = intdiv($totalDiscount, count($cartItemIds));
            $remainder = $totalDiscount - ($share * count($cartItemIds));
            foreach ($cartItemIds as $index => $cartItemId) {
                $result[$cartItemId][$key] = $share + ($index < $remainder ? 1 : 0);
            }

            return;
        }

        $assigned = 0;
        $fractions = [];
        foreach ($cartItemIds as $cartItemId) {
            $exact = ($totalDiscount * $weights[$cartItemId]) / $weightSum;
            $floor = (int) floor($exact);
            $result[$cartItemId][$key] = $floor;
            $assigned += $floor;
            $fractions[$cartItemId] = $exact - $floor;
        }

        $remainder = $totalDiscount - $assigned;
        arsort($fractions);
        foreach (array_keys($fractions) as $cartItemId) {
            if ($remainder <= 0) {
                break;
            }
            $result[$cartItemId][$key]++;
            $remainder--;
        }
    }
}
