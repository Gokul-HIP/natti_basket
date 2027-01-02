<?php

namespace App\Services;

use App\Enums\CartGiftClaimStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\Cart;
use App\Models\CartGiftClaim;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductPackage;
use App\Models\User;
use App\Support\QuantityScale;
use App\Support\ServiceabilityQuery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StorefrontCheckoutService
{
    public function __construct(
        private readonly CartService $carts,
        private readonly CartGiftService $gifts,
        private readonly CodeSequenceService $sequences,
        private readonly SystemSettingService $settings,
        private readonly AuditLogger $auditLogger,
        private readonly StorefrontCartPromotionService $promotions,
        private readonly CouponRedemptionService $couponRedemptions,
    ) {}

    /**
     * Place an unpaid storefront order from the customer's uncommitted cart rows.
     *
     * @param  array{
     *     customer_address_id: int,
     *     scheduled_delivery_date: string,
     *     delivery_slot: string,
     *     delivery_instructions?: ?string,
     *     idempotency_key: string,
     *     payment_method?: string,
     *     coupon_code?: string|null,
     *     wallet_paise?: int
     * }  $data
     */
    public function placeStorefrontOrder(User $customerUser, array $data): Order
    {
        $profile = $this->requireCustomerProfile($customerUser);
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'A valid checkout idempotency key is required.',
            ]);
        }

        $existing = Order::query()
            ->where('customer_profile_id', $profile->id)
            ->where('placement_idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing->load(['items', 'customerAddress']);
        }

        $address = $this->resolveOwnedAddress($profile, (int) ($data['customer_address_id'] ?? 0));
        $serviceArea = $address->serviceArea;
        if ($serviceArea === null || ! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'The selected address is not currently serviceable.',
            ]);
        }

        $delivery = ServiceabilityQuery::resolveDeliveryCharge($serviceArea);
        if (! $delivery['is_configured'] || $delivery['amount_paise'] === null) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'Delivery charge is not configured for this service area.',
            ]);
        }
        $deliveryChargePaise = max(0, (int) $delivery['amount_paise']);

        $slot = $this->resolveDeliverySlot((string) ($data['delivery_slot'] ?? ''));
        $deliveryDate = $this->resolveDeliveryDate((string) ($data['scheduled_delivery_date'] ?? ''));
        $instructions = $this->normalizeInstructions($data['delivery_instructions'] ?? null);
        $requestedWalletPaise = max(0, (int) ($data['wallet_paise'] ?? 0));

        app(CartAvailabilityService::class)->assertCartPayable($customerUser, $serviceArea);

        $summary = $this->carts->summarizeForUser($customerUser, $serviceArea);
        if ($summary['has_unavailable']) {
            throw ValidationException::withMessages([
                'cart' => 'Remove unavailable items before placing your order.',
            ]);
        }

        $giftPresentation = $this->gifts->presentForUser($customerUser, (int) $summary['purchasable_subtotal_paise']);
        if ($giftPresentation['has_ineligible_claims']) {
            throw ValidationException::withMessages([
                'gifts' => 'Resolve ineligible free-gift claims before placing your order.',
            ]);
        }

        $enteredCouponCode = $this->promotions->normalizeEnteredCode(
            isset($data['coupon_code']) ? (string) $data['coupon_code'] : null,
        );
        $priced = $this->promotions->priceForUser($customerUser, $enteredCouponCode);
        $merchandisePaise = (int) $priced['merchandise_subtotal_paise'];
        $promoDiscountPaise = (int) $priced['discount_paise'];
        $this->settings->validateMinimumOrderSubtotal($merchandisePaise, $promoDiscountPaise, 'cart');

        $snapshot = array_merge([
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'phone' => $address->recipient_mobile,
            'address_line_1' => $address->address_line_1,
            'address_line_2' => $address->address_line_2,
            'landmark' => $address->landmark,
            'pincode' => $address->pincode,
            'area_name' => $serviceArea->area?->name,
            'city_name' => $serviceArea->area?->city?->name,
        ], \App\Support\AddressPin::snapshotFields($address));

        try {
            return $this->sequences->withRetry(function () use (
                $customerUser,
                $profile,
                $address,
                $serviceArea,
                $snapshot,
                $deliveryChargePaise,
                $enteredCouponCode,
                $deliveryDate,
                $slot,
                $instructions,
                $idempotencyKey,
                $requestedWalletPaise,
            ): Order {
                return DB::transaction(function () use (
                    $customerUser,
                    $profile,
                    $address,
                    $serviceArea,
                    $snapshot,
                    $deliveryChargePaise,
                    $enteredCouponCode,
                    $deliveryDate,
                    $slot,
                    $instructions,
                    $idempotencyKey,
                    $requestedWalletPaise,
                ): Order {
                    $replay = Order::query()
                        ->where('customer_profile_id', $profile->id)
                        ->where('placement_idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();
                    if ($replay !== null) {
                        return $replay->load(['items', 'customerAddress']);
                    }

                    $cart = Cart::query()
                        ->where('user_id', $customerUser->id)
                        ->lockForUpdate()
                        ->first();

                    if ($cart === null) {
                        throw ValidationException::withMessages([
                            'cart' => 'Your cart is empty.',
                        ]);
                    }

                    $packageItems = CartItem::query()
                        ->where('cart_id', $cart->id)
                        ->whereNull('committed_order_id')
                        ->with(['product.category', 'product.storeInventories', 'package'])
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $basketLines = CartWeeklyBasketLine::query()
                        ->where('cart_id', $cart->id)
                        ->whereNull('committed_order_id')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $giftClaims = CartGiftClaim::query()
                        ->where('cart_id', $cart->id)
                        ->whereNull('committed_order_id')
                        ->where('status', CartGiftClaimStatus::Claimed)
                        ->with(['product.category', 'product.storeInventories', 'package', 'rule'])
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    if ($packageItems->isEmpty() && $basketLines->isEmpty()) {
                        throw ValidationException::withMessages([
                            'cart' => 'Your cart is empty.',
                        ]);
                    }

                    foreach ($packageItems as $item) {
                        if ($item->committed_order_id !== null) {
                            throw ValidationException::withMessages([
                                'cart' => 'A cart item was committed by another checkout. Please review your cart and try again.',
                            ]);
                        }
                        $availability = $this->carts->resolveAvailability($item);
                        if (! $availability->isPurchasable()) {
                            throw ValidationException::withMessages([
                                'cart' => ($item->product?->name ?? 'An item').' is no longer available.',
                            ]);
                        }
                        $maxUnits = $this->carts->maxPurchasableUnitsFor($item->product, $item->package);
                        if ((int) $item->quantity > $maxUnits) {
                            throw ValidationException::withMessages([
                                'cart' => 'Only '.$maxUnits.' units of '.($item->product?->name ?? 'an item').' are available.',
                            ]);
                        }
                    }

                    $lineSubtotal = 0;
                    foreach ($packageItems as $item) {
                        $lineSubtotal += (int) $item->package->selling_price_paise * (int) $item->quantity;
                    }
                    foreach ($basketLines as $line) {
                        $lineSubtotal += (int) $line->selling_price_paise_snapshot * (int) $line->quantity;
                    }

                    // Re-price against locked cart rows so browser-supplied discounts cannot win.
                    $lockedPriced = $this->promotions->priceForUser($customerUser, $enteredCouponCode);
                    if ((int) $lockedPriced['merchandise_subtotal_paise'] !== $lineSubtotal) {
                        throw ValidationException::withMessages([
                            'cart' => 'Your cart changed during checkout. Please review and try again.',
                        ]);
                    }

                    $lockedDiscount = (int) $lockedPriced['discount_paise'];
                    $this->settings->validateMinimumOrderSubtotal($lineSubtotal, $lockedDiscount, 'cart');

                    $winningCoupon = $lockedPriced['coupon'];
                    $couponCalculation = $lockedPriced['coupon_calculation'];
                    $mainCouponDiscount = (int) $lockedPriced['main_coupon_discount_paise'];
                    $altCouponDiscount = (int) $lockedPriced['alternative_coupon_discount_paise'];
                    $couponDiscount = (int) $lockedPriced['coupon_discount_paise'];
                    $dealDiscount = (int) $lockedPriced['deal_discount_paise'];
                    $packageDiscounts = $lockedPriced['package_discounts'];
                    $packageDeals = $lockedPriced['package_deals'] ?? [];
                    $payable = $lineSubtotal - $lockedDiscount + $deliveryChargePaise;

                    // The wallet amount comes from the checkout attempt, never the browser; re-checked here against
                    // the live price and minimum so a cap that tightened after payment began cannot be exceeded.
                    if ($requestedWalletPaise > app(WalletCheckoutPolicy::class)->maxUsablePaise($payable)) {
                        throw InsufficientWalletBalanceException::balanceChanged();
                    }

                    $orderCode = $this->sequences->nextCode('order_code', 'NB-ORD-', 5);

                    $order = Order::query()->create([
                        'order_code' => $orderCode,
                        'customer_profile_id' => $profile->id,
                        'customer_address_id' => $address->id,
                        'service_area_id' => $serviceArea->id,
                        'delivery_address_snapshot' => $snapshot,
                        'order_status' => OrderStatus::PendingPayment,
                        'payment_status' => OrderPaymentStatus::Unpaid,
                        'reservation_status' => OrderReservationStatus::Unreserved,
                        'delivery_status' => OrderDeliveryStatus::Unassigned,
                        'subtotal_paise' => $lineSubtotal,
                        'discount_paise' => $lockedDiscount,
                        'deal_discount_paise' => $dealDiscount,
                        'main_coupon_discount_paise' => $mainCouponDiscount,
                        'alternative_coupon_discount_paise' => $altCouponDiscount,
                        'coupon_discount_paise' => $couponDiscount,
                        'admin_adjustment_paise' => 0,
                        'delivery_charge_paise' => $deliveryChargePaise,
                        'payable_amount_paise' => $payable,
                        'wallet_paise' => min($payable, $requestedWalletPaise),
                        'currency' => 'INR',
                        'scheduled_delivery_date' => $deliveryDate->toDateString(),
                        'delivery_slot' => $slot->value,
                        'delivery_instructions' => $instructions,
                        'delivery_instructions_snapshot' => null,
                        'source_channel' => 'storefront',
                        'placement_idempotency_key' => $idempotencyKey,
                        'applied_coupon_id' => $winningCoupon?->id,
                        'applied_coupon_code_snapshot' => $winningCoupon?->code,
                        'entered_coupon_code_snapshot' => $enteredCouponCode,
                        'promotion_snapshot' => $lockedPriced['promotion_snapshot'],
                        'placed_at' => now(),
                        'created_by' => $customerUser->id,
                        'updated_by' => $customerUser->id,
                    ]);

                    $earnsCashback = app(OrderCashbackService::class)->orderQualifiesForCashback($lineSubtotal - $lockedDiscount);

                    foreach ($packageItems as $item) {
                        $this->createPackageOrderItem(
                            $order,
                            $item,
                            $packageDiscounts[(int) $item->id] ?? null,
                            $packageDeals[(int) $item->id] ?? null,
                            $earnsCashback,
                        );
                    }

                    foreach ($basketLines as $line) {
                        $this->createBasketOrderItem($order, $line);
                    }

                    foreach ($giftClaims as $claim) {
                        $this->createGiftOrderItem($order, $claim);
                    }

                    if ($winningCoupon !== null && $couponCalculation !== null) {
                        $this->couponRedemptions->reserve(
                            $winningCoupon,
                            $profile,
                            'storefront-order-'.$order->id,
                            [
                                'eligible_subtotal_paise' => (int) $couponCalculation['eligible_subtotal_paise'],
                                'non_eligible_subtotal_paise' => (int) $couponCalculation['non_eligible_subtotal_paise'],
                                'main_discount_paise' => (int) $couponCalculation['main_discount_paise'],
                                'alternative_discount_paise' => (int) $couponCalculation['alternative_discount_paise'],
                                'total_discount_paise' => (int) $couponCalculation['total_discount_paise'],
                            ],
                            $order->id,
                        );
                    }

                    $this->commitSourceRows($order, $packageItems->pluck('id')->all(), $basketLines->pluck('id')->all(), $giftClaims->pluck('id')->all());

                    $this->auditLogger->log(
                        action: 'orders.storefront_placed',
                        subject: $order,
                        targetLabel: $order->order_code,
                        newState: [
                            'order_status' => $order->order_status->value,
                            'payable_amount_paise' => $order->payable_amount_paise,
                            'coupon_discount_paise' => $order->coupon_discount_paise,
                            'applied_coupon_code' => $order->applied_coupon_code_snapshot,
                            'package_lines' => $packageItems->count(),
                            'basket_lines' => $basketLines->count(),
                            'gift_lines' => $giftClaims->count(),
                        ],
                    );

                    // Admin OrderPlaced is dispatched only after verified payment capture
                    // (see CheckoutPaymentAttemptService / OrderPaymentService).

                    return $order->load(['items', 'customerAddress']);
                });
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Order::query()
                ->where('customer_profile_id', $profile->id)
                ->where('placement_idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing->load(['items', 'customerAddress']);
            }

            throw $exception;
        }
    }

    /**
     * @param  list<int>  $cartItemIds
     * @param  list<int>  $basketLineIds
     * @param  list<int>  $giftClaimIds
     */
    private function commitSourceRows(Order $order, array $cartItemIds, array $basketLineIds, array $giftClaimIds): void
    {
        if ($cartItemIds !== []) {
            $affected = CartItem::query()
                ->whereIn('id', $cartItemIds)
                ->whereNull('committed_order_id')
                ->update(['committed_order_id' => $order->id]);

            if ($affected !== count($cartItemIds)) {
                throw ValidationException::withMessages([
                    'cart' => 'A cart item was committed by another checkout. Please review your cart and try again.',
                ]);
            }
        }

        if ($basketLineIds !== []) {
            $affected = CartWeeklyBasketLine::query()
                ->whereIn('id', $basketLineIds)
                ->whereNull('committed_order_id')
                ->update(['committed_order_id' => $order->id]);

            if ($affected !== count($basketLineIds)) {
                throw ValidationException::withMessages([
                    'cart' => 'A weekly basket line was committed by another checkout. Please review your cart and try again.',
                ]);
            }
        }

        if ($giftClaimIds !== []) {
            $affected = CartGiftClaim::query()
                ->whereIn('id', $giftClaimIds)
                ->whereNull('committed_order_id')
                ->update(['committed_order_id' => $order->id]);

            if ($affected !== count($giftClaimIds)) {
                throw ValidationException::withMessages([
                    'cart' => 'A free-gift claim was committed by another checkout. Please review your cart and try again.',
                ]);
            }
        }
    }

    /**
     * @param  array{main_coupon_discount_paise: int, alternative_coupon_discount_paise: int}|null  $couponShare
     * @param  array{deal_campaign_product_id: int, regular_unit_price_paise: int, deal_unit_price_paise: int, deal_discount_paise: int}|null  $deal  Server-resolved live deal snapshot for this line
     */
    private function createPackageOrderItem(Order $order, CartItem $item, ?array $couponShare = null, ?array $deal = null, bool $earnsCashback = true): void
    {
        $product = $item->product;
        $package = $item->package;
        if ($product === null || $package === null) {
            throw ValidationException::withMessages([
                'cart' => 'A cart package is no longer available.',
            ]);
        }

        $regularUnitPrice = (int) $package->selling_price_paise;
        $dealUnitPrice = $deal !== null ? (int) $deal['deal_unit_price_paise'] : null;
        $dealDiscount = $deal !== null ? (int) $deal['deal_discount_paise'] : 0;
        $qty = (int) $item->quantity;
        $lineSubtotal = $regularUnitPrice * $qty;
        $mainCoupon = (int) ($couponShare['main_coupon_discount_paise'] ?? 0);
        $altCoupon = (int) ($couponShare['alternative_coupon_discount_paise'] ?? 0);
        $packageMilli = QuantityScale::fromDb($package->quantity);
        $netLine = max(0, $lineSubtotal - $dealDiscount - $mainCoupon - $altCoupon);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'product_name_snapshot' => $product->name,
            'package_label_snapshot' => $package->label(),
            'package_quantity_milli_snapshot' => $packageMilli,
            'sku_code_snapshot' => $product->sku,
            'unit_quantity_snapshot' => (int) $product->unit_quantity,
            'unit_of_measure_snapshot' => $package->unit_of_measure->value,
            // Phase 10 convention (see OrderService): unit_price_paise is always the regular price;
            // the charged deal unit lives in deal_unit_price_paise.
            'unit_price_paise' => $regularUnitPrice,
            'selling_price_paise_snapshot' => $regularUnitPrice,
            'mrp_paise_snapshot' => $package->actual_price_paise !== null ? (int) $package->actual_price_paise : null,
            'regular_unit_price_paise' => $regularUnitPrice,
            'deal_unit_price_paise' => $dealUnitPrice,
            'deal_campaign_product_id' => $deal['deal_campaign_product_id'] ?? null,
            'deal_discount_paise' => $dealDiscount,
            'main_coupon_discount_paise' => $mainCoupon,
            'alternative_coupon_discount_paise' => $altCoupon,
            'admin_adjustment_paise' => 0,
            'net_line_paise' => $netLine,
            'cashback_paise' => $earnsCashback ? app(OrderCashbackService::class)->snapshotPaise($product, $netLine, $qty) : 0,
            'quantity' => QuantityScale::toDbString($qty * QuantityScale::SCALE),
            'line_subtotal_paise' => $lineSubtotal,
            'source_cart_item_id' => $item->id,
        ]);
    }

    private function createBasketOrderItem(Order $order, CartWeeklyBasketLine $line): void
    {
        $qty = (int) $line->quantity;
        $unitSell = (int) $line->selling_price_paise_snapshot;
        $unitMrp = (int) $line->mrp_paise_snapshot;
        $components = $this->enrichBasketComponents(
            is_array($line->components_snapshot) ? $line->components_snapshot : [],
        );

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'product_id' => null,
            'weekly_basket_id' => $line->weekly_basket_id,
            'product_name_snapshot' => $line->name_snapshot,
            'unit_quantity_snapshot' => null,
            'unit_of_measure_snapshot' => null,
            'unit_price_paise' => $unitSell,
            'selling_price_paise_snapshot' => $unitSell,
            'mrp_paise_snapshot' => $unitMrp,
            'regular_unit_price_paise' => $unitSell,
            'deal_discount_paise' => 0,
            'main_coupon_discount_paise' => 0,
            'alternative_coupon_discount_paise' => 0,
            'admin_adjustment_paise' => 0,
            'net_line_paise' => $unitSell * $qty,
            'quantity' => QuantityScale::toDbString($qty * QuantityScale::SCALE),
            'line_subtotal_paise' => $unitSell * $qty,
            'components_snapshot' => $components,
            'source_cart_weekly_basket_line_id' => $line->id,
        ]);
    }

    private function createGiftOrderItem(Order $order, CartGiftClaim $claim): void
    {
        $product = $claim->product;
        $package = $claim->package;
        if ($product === null || $package === null) {
            throw ValidationException::withMessages([
                'gifts' => 'A claimed free gift is no longer available.',
            ]);
        }

        $packageMilli = QuantityScale::fromDb($package->quantity);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::FreeGift,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'cart_gift_rule_id' => $claim->cart_gift_rule_id,
            'product_name_snapshot' => $product->name,
            'package_label_snapshot' => $package->label(),
            'package_quantity_milli_snapshot' => $packageMilli,
            'sku_code_snapshot' => $product->sku,
            'unit_quantity_snapshot' => (int) $product->unit_quantity,
            'unit_of_measure_snapshot' => $package->unit_of_measure->value,
            'unit_price_paise' => 0,
            'selling_price_paise_snapshot' => 0,
            'mrp_paise_snapshot' => $package->actual_price_paise !== null ? (int) $package->actual_price_paise : null,
            'regular_unit_price_paise' => 0,
            'deal_discount_paise' => 0,
            'main_coupon_discount_paise' => 0,
            'alternative_coupon_discount_paise' => 0,
            'admin_adjustment_paise' => 0,
            'net_line_paise' => 0,
            'quantity' => QuantityScale::toDbString(QuantityScale::SCALE),
            'line_subtotal_paise' => 0,
            'source_cart_gift_claim_id' => $claim->id,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @return list<array<string, mixed>>
     */
    private function enrichBasketComponents(array $components): array
    {
        $enriched = [];
        foreach ($components as $component) {
            $row = $component;
            if (! isset($row['package_quantity_milli'])) {
                $packageId = (int) ($row['product_package_id'] ?? 0);
                $package = $packageId > 0 ? ProductPackage::query()->find($packageId) : null;
                $row['package_quantity_milli'] = $package !== null
                    ? QuantityScale::fromDb($package->quantity)
                    : 0;
            }
            $enriched[] = $row;
        }

        return $enriched;
    }

    private function requireCustomerProfile(User $user): CustomerProfile
    {
        $profile = CustomerProfile::query()->where('user_id', $user->id)->first();
        if ($profile === null) {
            throw ValidationException::withMessages([
                'customer' => 'Only customers can place storefront orders.',
            ]);
        }

        return $profile;
    }

    private function resolveOwnedAddress(CustomerProfile $profile, int $addressId): CustomerAddress
    {
        if ($addressId < 1) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'Please select a delivery address.',
            ]);
        }

        $address = CustomerAddress::query()
            ->with(['serviceArea.area.city'])
            ->where('customer_profile_id', $profile->id)
            ->whereKey($addressId)
            ->first();

        if ($address === null) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'The selected address was not found.',
            ]);
        }

        return $address;
    }

    private function resolveDeliverySlot(string $raw): DeliverySlot
    {
        $slot = DeliverySlot::tryFrom(strtolower(trim($raw)));
        if ($slot === null) {
            throw ValidationException::withMessages([
                'delivery_slot' => 'Choose Morning, Afternoon, or Evening.',
            ]);
        }

        return $slot;
    }

    private function resolveDeliveryDate(string $raw): Carbon
    {
        $raw = trim($raw);
        if ($raw === '') {
            throw ValidationException::withMessages([
                'scheduled_delivery_date' => 'Choose a delivery date.',
            ]);
        }

        try {
            $date = Carbon::parse($raw, 'Asia/Kolkata')->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'scheduled_delivery_date' => 'Enter a valid delivery date.',
            ]);
        }

        $min = Carbon::now('Asia/Kolkata')->startOfDay()->addDay();
        if ($date->lt($min)) {
            throw ValidationException::withMessages([
                'scheduled_delivery_date' => 'Delivery date must be tomorrow or later.',
            ]);
        }

        return $date;
    }

    private function normalizeInstructions(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > 500) {
            throw ValidationException::withMessages([
                'delivery_instructions' => 'Delivery instructions may not exceed 500 characters.',
            ]);
        }

        return $text;
    }
}
