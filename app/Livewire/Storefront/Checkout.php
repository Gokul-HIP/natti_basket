<?php

namespace App\Livewire\Storefront;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Livewire\Concerns\InteractsWithReferralCode;
use App\Models\CheckoutPaymentAttempt;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\OrderCashbackService;
use App\Services\StorefrontCartPromotionService;
use App\Services\WalletCheckoutPolicy;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class Checkout extends Component
{
    use InteractsWithReferralCode;

    public int $customerAddressId = 0;

    public string $scheduledDeliveryDate = '';

    public string $deliverySlot = 'morning';

    public string $deliveryInstructions = '';

    public string $paymentMethod = 'upi';

    public string $idempotencyKey = '';

    public string $couponCodeInput = '';

    public string $appliedCouponCode = '';

    public string $couponMessage = '';

    public bool $awaitingGateway = false;

    public string $razorpayOrderId = '';

    public string $razorpayKeyId = '';

    public string $placedOrderCode = '';

    public string $checkoutAttemptReference = '';

    public int $checkoutAttemptAmountPaise = 0;

    public string $paymentMessage = '';

    public bool $useWallet = false;

    public function mount(): void
    {
        $user = Auth::user();
        if ($user === null || $user->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.checkout')]), navigate: false);

            return;
        }

        if ($this->idempotencyKey === '') {
            $this->idempotencyKey = (string) Str::uuid();
        }

        if ($this->scheduledDeliveryDate === '') {
            $this->scheduledDeliveryDate = Carbon::now('Asia/Kolkata')->startOfDay()->addDay()->toDateString();
        }

        if ($this->deliverySlot === '' || DeliverySlot::tryFrom($this->deliverySlot) === null) {
            $this->deliverySlot = DeliverySlot::Morning->value;
        }

        if ($this->customerAddressId === 0) {
            $defaultId = CustomerAddress::query()
                ->where('customer_profile_id', $user->customerProfile->id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->value('id');
            $this->customerAddressId = (int) ($defaultId ?? 0);
        }
    }

    protected function referralCustomer(): ?User
    {
        return Auth::user();
    }

    public function updatedScheduledDeliveryDate(): void
    {
        if (DeliverySlot::tryFrom($this->deliverySlot) === null) {
            $this->deliverySlot = DeliverySlot::Morning->value;
        }
        $this->rotateIdempotencyKey();
    }

    public function updatedUseWallet(): void
    {
        $this->resetErrorBag('wallet');
        $this->rotateIdempotencyKey();
    }

    public function updatedCustomerAddressId(): void
    {
        if (DeliverySlot::tryFrom($this->deliverySlot) === null) {
            $this->deliverySlot = DeliverySlot::Morning->value;
        }
        $this->rotateIdempotencyKey();
    }

    public function selectDeliverySlot(string $slot): void
    {
        if (DeliverySlot::tryFrom($slot) === null) {
            return;
        }

        $this->deliverySlot = $slot;
        $this->resetErrorBag('deliverySlot');
        $this->rotateIdempotencyKey();
    }

    public function applyCoupon(StorefrontCartPromotionService $promotions): void
    {
        $user = Auth::user();
        if ($user === null || $user->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.checkout')]), navigate: false);

            return;
        }

        $this->couponMessage = '';
        $this->resetErrorBag('couponCodeInput');

        try {
            $promotions->assertStorefrontCouponsEnabled();
        } catch (ValidationException $exception) {
            $this->addError('couponCodeInput', $exception->errors()['coupon_code'][0] ?? 'Coupons are currently unavailable.');

            return;
        }

        $nextCode = $promotions->normalizeEnteredCode($this->couponCodeInput);
        if ($nextCode === null) {
            $this->addError('couponCodeInput', 'Enter a coupon code to apply.');

            return;
        }

        $this->rotateIdempotencyKey();
        $this->selectCouponCode($user, $promotions, $nextCode, fromAutomaticOffer: false);
    }

    public function useAutomaticOffer(string $code, StorefrontCartPromotionService $promotions): void
    {
        $user = Auth::user();
        if ($user === null || $user->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.checkout')]), navigate: false);

            return;
        }

        $this->couponMessage = '';
        $this->resetErrorBag('couponCodeInput');

        try {
            $promotions->assertStorefrontCouponsEnabled();
        } catch (ValidationException $exception) {
            $this->addError('couponCodeInput', $exception->errors()['coupon_code'][0] ?? 'Coupons are currently unavailable.');

            return;
        }

        $nextCode = $promotions->normalizeEnteredCode($code);
        if ($nextCode === null) {
            $this->addError('couponCodeInput', 'This offer is not available.');

            return;
        }

        // Idempotent: repeated Use of the same offer does not re-price into a new selection.
        if ($this->appliedCouponCode === $nextCode) {
            $this->couponMessage = 'Offer already applied.';

            return;
        }

        $this->rotateIdempotencyKey();
        $this->selectCouponCode($user, $promotions, $nextCode, fromAutomaticOffer: true);
    }

    public function removeCoupon(): void
    {
        $this->appliedCouponCode = '';
        $this->couponCodeInput = '';
        $this->couponMessage = 'Coupon removed.';
        $this->resetErrorBag('couponCodeInput');
        $this->rotateIdempotencyKey();
        $user = Auth::user();
        if ($user !== null) {
            app(CheckoutPaymentAttemptService::class)->supersedeOpenAttemptsForUser($user);
        }
    }

    private function selectCouponCode(
        User $user,
        StorefrontCartPromotionService $promotions,
        string $nextCode,
        bool $fromAutomaticOffer,
    ): void {
        // The same validity check the pay-time server validation uses (scope, minimum, window, usage limits).
        $check = $promotions->validateCouponForUser($user, $nextCode);
        if (! $check['ok']) {
            $this->addError('couponCodeInput', (string) $check['message']);

            return;
        }

        $priced = $promotions->priceForUser($user, $nextCode);
        $winner = $priced['coupon'];

        if ($winner === null || (int) $priced['coupon_discount_paise'] <= 0) {
            $this->addError(
                'couponCodeInput',
                $fromAutomaticOffer
                    ? 'This offer is not valid for the current cart.'
                    : $promotions->rejectionMessageForUser($user, $nextCode),
            );

            return;
        }

        $this->appliedCouponCode = (string) $winner->code;
        $this->couponCodeInput = $fromAutomaticOffer ? '' : (string) $winner->code;

        if (! $priced['entered_coupon_applied'] && ! $fromAutomaticOffer) {
            $this->couponMessage = 'A better automatic offer is applied instead of '.$nextCode.'.';
        } else {
            $this->couponMessage = (string) ($priced['application_message'] ?? ('Coupon '.$winner->code.' applied.'));
        }
    }

    public function placeOrder(
        CheckoutPaymentAttemptService $attempts,
        PaymentGatewayInterface $gateway,
    ): void {
        $user = Auth::user();
        if ($user === null || $user->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.checkout')]), navigate: false);

            return;
        }

        $this->paymentMessage = '';
        $this->resetErrorBag();

        try {
            $this->validate([
                'customerAddressId' => ['required', 'integer', 'min:1'],
                'scheduledDeliveryDate' => ['required', 'date'],
                'deliverySlot' => ['required', Rule::in(array_keys(DeliverySlot::options()))],
                'deliveryInstructions' => ['nullable', 'string', 'max:500'],
                'paymentMethod' => ['required', Rule::in(array_keys(OrderPaymentMethod::options()))],
            ]);
        } catch (ValidationException $exception) {
            $this->mapCheckoutErrors($exception);

            throw $exception;
        }

        // An applied coupon that stopped being valid is removed and the totals recomputed; nothing is charged
        // until the customer has seen the new total.
        $removedCouponMessage = $this->dropInvalidAppliedCoupon($user, app(StorefrontCartPromotionService::class));
        if ($removedCouponMessage !== null) {
            $this->paymentMessage = $this->couponMessage;

            return;
        }

        // Re-open the same gateway attempt while fingerprint/idempotency still match.
        if ($this->awaitingGateway && $this->razorpayOrderId !== '' && $this->checkoutAttemptReference !== '') {
            $existing = CheckoutPaymentAttempt::query()
                ->where('public_reference', $this->checkoutAttemptReference)
                ->where('customer_profile_id', $user->customerProfile->id)
                ->first();

            if ($existing !== null && $existing->razorpay_order_id === $this->razorpayOrderId) {
                $this->openRazorpayCheckoutModal($user, $existing);

                return;
            }
        }

        $couponCodeForPlacement = app(StorefrontCartPromotionService::class)->storefrontCouponsEnabled()
            && $this->appliedCouponCode !== ''
            ? $this->appliedCouponCode
            : null;

        $payload = [
            'customer_address_id' => $this->customerAddressId,
            'scheduled_delivery_date' => $this->scheduledDeliveryDate,
            'delivery_slot' => $this->deliverySlot,
            'delivery_instructions' => $this->deliveryInstructions,
            'payment_method' => $this->paymentMethod,
            'idempotency_key' => 'pay-'.$this->idempotencyKey,
            'coupon_code' => $couponCodeForPlacement,
            'use_wallet' => $this->useWallet,
        ];

        try {
            if ($gateway->isSandbox()) {
                $order = $attempts->initiateAndCompleteSandbox($user, $payload);
                session()->put('storefront.confirmed_order_code', $order->order_code);
                $this->redirect(route('storefront.order-confirmation'), navigate: false);

                return;
            }

            $started = $attempts->initiate($user, $payload);
            $attempt = $started['attempt'];

            // The wallet covers everything: no Razorpay step, same locked finalize as a verified capture.
            if ((int) $attempt->amount_paise === 0) {
                $result = $attempts->completeWalletOnly($user, $attempt);
                $order = $result['order'] ?? null;

                if ($order !== null) {
                    session()->put('storefront.confirmed_order_code', $order->order_code);
                    $this->redirect(route('storefront.order-confirmation'), navigate: false);

                    return;
                }

                $this->rotateIdempotencyKey();
                $this->paymentMessage = (string) ($attempt->fresh()?->failure_message ?: 'Wallet balance changed, please retry.');
                $this->addError('wallet', $this->paymentMessage);

                return;
            }

            $this->checkoutAttemptReference = $attempt->public_reference;
            $this->checkoutAttemptAmountPaise = (int) $attempt->amount_paise;
            $this->placedOrderCode = '';
            $this->razorpayOrderId = (string) $attempt->razorpay_order_id;
            $this->razorpayKeyId = $started['key_id'];
            $this->awaitingGateway = true;

            $this->openRazorpayCheckoutModal($user, $attempt);
        } catch (ValidationException $exception) {
            $this->mapCheckoutErrors($exception);
            $this->awaitingGateway = false;

            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->awaitingGateway = false;
            $this->paymentMessage = 'Unable to start the payment. Please try again.';
            $this->addError('payment', $this->paymentMessage);
        }
    }

    public function confirmRazorpayPayment(string $razorpayPaymentId, string $signature): void
    {
        $user = Auth::user();
        if ($user === null || $this->razorpayOrderId === '') {
            return;
        }

        $this->paymentMessage = '';

        try {
            $result = app(CheckoutPaymentAttemptService::class)->confirmSignature(
                $user,
                $this->razorpayOrderId,
                $razorpayPaymentId,
                $signature,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->paymentMessage = 'We could not verify that payment. If money was deducted, it will be reconciled automatically. You can try Pay again.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        $order = $result['order'] ?? null;
        if ($order === null && in_array($result['outcome'] ?? null, ['repriced', 'repriced_duplicate'], true)) {
            $this->awaitingGateway = false;
            $this->paymentMessage = 'Prices changed while your payment was being processed, so no order was placed. The amount paid is being refunded and your cart is unchanged.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        if ($order === null) {
            $this->paymentMessage = 'Payment was received but the order could not be confirmed yet. Support has been notified.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        session()->put('storefront.confirmed_order_code', $order->order_code);
        $this->redirect(route('storefront.order-confirmation'), navigate: false);
    }

    public function paymentDismissed(): void
    {
        if ($this->checkoutAttemptReference !== '') {
            $attempt = CheckoutPaymentAttempt::query()
                ->where('public_reference', $this->checkoutAttemptReference)
                ->first();
            if ($attempt !== null) {
                app(CheckoutPaymentAttemptService::class)->markAbandoned($attempt);
            }
        }

        $this->awaitingGateway = false;
        $this->paymentMessage = 'Payment was not completed. Your cart is unchanged — you can retry from Checkout or My Orders.';
    }

    private function openRazorpayCheckoutModal(User $user, CheckoutPaymentAttempt $attempt): void
    {
        $profile = $user->customerProfile;
        $attempt->loadMissing('customerAddress');
        $addressPhone = $attempt->customerAddress?->recipient_mobile;

        $payload = [
            'keyId' => $this->razorpayKeyId,
            'orderId' => $this->razorpayOrderId,
            'amount' => (int) $attempt->amount_paise,
            'currency' => 'INR',
            'orderCode' => $attempt->public_reference,
            'name' => (string) ($attempt->customerAddress?->recipient_name ?? $user->name ?? ''),
            'email' => (string) ($user->email ?? ''),
            'contact' => (string) ($addressPhone ?? $profile?->alternate_mobile_number ?? ''),
            'method' => $this->paymentMethod,
        ];

        $this->js('window.naatiOpenRazorpayCheckout('.Js::from($payload).')');
    }

    /**
     * Same check the pay-time server validation uses. Returns the reason when the applied coupon was removed.
     */
    private function dropInvalidAppliedCoupon(User $user, StorefrontCartPromotionService $promotions): ?string
    {
        if ($this->appliedCouponCode === '' || ! $promotions->storefrontCouponsEnabled()) {
            return null;
        }

        $check = $promotions->validateCouponForUser($user, $this->appliedCouponCode);
        if ($check['ok']) {
            return null;
        }

        $this->appliedCouponCode = '';
        $this->couponCodeInput = '';
        $this->couponMessage = $check['message'].' It was removed — please review your total.';
        $this->resetErrorBag('couponCodeInput');
        $this->rotateIdempotencyKey();

        return (string) $check['message'];
    }

    private function rotateIdempotencyKey(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $this->awaitingGateway = false;
        $this->razorpayOrderId = '';
        $this->checkoutAttemptReference = '';
        $this->checkoutAttemptAmountPaise = 0;
        $this->placedOrderCode = '';
    }

    private function mapCheckoutErrors(ValidationException $exception): void
    {
        $map = [
            'coupon' => 'couponCodeInput',
            'customer_address_id' => 'customerAddressId',
            'delivery_slot' => 'deliverySlot',
            'scheduled_delivery_date' => 'scheduledDeliveryDate',
            'delivery_instructions' => 'deliveryInstructions',
            'gifts' => 'payment',
            'cart' => 'cart',
            'payment' => 'payment',
            'payment_method' => 'paymentMethod',
            'idempotency_key' => 'payment',
            'customer' => 'payment',
            'order' => 'payment',
        ];

        foreach ($exception->errors() as $key => $messages) {
            $target = $map[$key] ?? $key;
            if ($key === 'wallet') {
                // The balance moved since the total was shown; the next Pay starts from the fresh balance.
                $this->rotateIdempotencyKey();
            }
            foreach ($messages as $message) {
                $this->addError($target, $message);
                if (in_array($target, ['payment', 'cart', 'couponCodeInput', 'wallet'], true)) {
                    $this->paymentMessage = $message;
                }
            }
        }
    }

    public function render(
        CartService $carts,
        CartGiftService $gifts,
        StorefrontCartPromotionService $promotions,
        WalletCheckoutPolicy $walletPolicy,
    ): View {
        $user = Auth::user();
        $summary = null;
        $addresses = collect();
        $selected = null;
        $deliveryPaise = 0;
        $deliveryConfigured = false;

        if ($user?->customerProfile !== null) {
            $addresses = CustomerAddress::query()
                ->with(['serviceArea.area.city'])
                ->where('customer_profile_id', $user->customerProfile->id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get();
            $selected = $addresses->firstWhere('id', $this->customerAddressId);
            if ($selected?->serviceArea !== null) {
                $resolved = ServiceabilityQuery::resolveDeliveryCharge($selected->serviceArea);
                $deliveryConfigured = (bool) $resolved['is_configured'] && $resolved['amount_paise'] !== null;
                $deliveryPaise = $deliveryConfigured ? max(0, (int) $resolved['amount_paise']) : 0;
            }
        }

        $summary = $user !== null ? $carts->summarizeForUser($user, $selected?->serviceArea) : null;

        $storefrontCouponsEnabled = $promotions->storefrontCouponsEnabled();
        if ($user !== null) {
            $this->dropInvalidAppliedCoupon($user, $promotions);
        }
        $selectedCode = $storefrontCouponsEnabled && $this->appliedCouponCode !== ''
            ? $this->appliedCouponCode
            : null;

        $promo = $user !== null
            ? $promotions->priceForUser($user, $selectedCode)
            : null;

        $merchandisePaise = (int) ($promo['merchandise_subtotal_paise'] ?? $summary['purchasable_subtotal_paise'] ?? 0);
        $couponDiscountPaise = $storefrontCouponsEnabled ? (int) ($promo['coupon_discount_paise'] ?? 0) : 0;
        $dealDiscountPaise = (int) ($promo['deal_discount_paise'] ?? 0);
        $merchandiseNetPaise = (int) ($promo['merchandise_net_paise'] ?? $merchandisePaise);
        $minimumPaise = (int) ($promo['minimum_order_value_paise'] ?? $summary['minimum_order_value_paise'] ?? 0);
        $belowMinimum = (bool) ($promo['below_minimum'] ?? ($merchandiseNetPaise < $minimumPaise));
        // Gift milestones use the same basis as the cart page: charged merchandise before coupons.
        $giftPanel = $user !== null
            ? $gifts->presentForUser($user, $merchandisePaise - $dealDiscountPaise)
            : ['claims' => [], 'has_ineligible_claims' => false];

        $dates = [];
        $start = Carbon::now('Asia/Kolkata')->startOfDay()->addDay();
        for ($i = 0; $i < 7; $i++) {
            $date = $start->copy()->addDays($i);
            $dates[] = [
                'iso' => $date->toDateString(),
                'label' => $date->format('D j M'),
            ];
        }

        // Avoid the view key "slots" — Blade/Livewire layout rendering reserves $slots.
        $availableDeliverySlots = DeliverySlot::checkoutOptions();
        $appliedCoupon = $couponDiscountPaise > 0 ? ($promo['coupon'] ?? null) : null;
        $availableAutomaticOffers = $storefrontCouponsEnabled
            ? ($promo['available_automatic_offers'] ?? [])
            : [];

        $grandTotalPaise = $merchandiseNetPaise + $deliveryPaise;
        $walletSummary = $user !== null
            ? $walletPolicy->summaryFor($user, $this->useWallet && $deliveryConfigured, $grandTotalPaise)
            : null;
        if ($walletSummary !== null && $walletSummary['usable_paise'] <= 0) {
            $this->useWallet = false;
        }
        $walletBalancePaise = (int) ($walletSummary['balance_paise'] ?? 0);
        $walletAppliedPaise = (int) ($walletSummary['applied_paise'] ?? 0);

        $cashbackHint = $user !== null
            ? app(OrderCashbackService::class)->minimumHintFor($user, $merchandiseNetPaise)
            : null;
        $styles = ['tokens', 'base', 'layout', 'components', 'pages', 'checkout-pages'];
        if ($cashbackHint !== null) {
            $styles[] = 'cashback';
        }

        $referralState = $this->referralCheckoutState();
        if ($referralState['state'] !== 'hidden') {
            $styles[] = 'referral';
        }

        return view('storefrontend.pages.checkout', [
            'referralState' => $referralState,
            'referralMessage' => $this->referralMessage,
            'cashbackHint' => $cashbackHint,
            'walletSummary' => $walletSummary,
            'walletBalancePaise' => $walletBalancePaise,
            'walletAppliedPaise' => $walletAppliedPaise,
            'payableAfterWalletPaise' => max(0, $grandTotalPaise - $walletAppliedPaise),
            'summary' => $summary,
            'addresses' => $addresses,
            'selectedAddress' => $selected,
            'giftClaims' => collect($giftPanel['claims'] ?? [])->where('status', 'claimed')->values(),
            'dates' => $dates,
            'availableDeliverySlots' => $availableDeliverySlots,
            'paymentMethods' => OrderPaymentMethod::options(),
            'merchandisePaise' => $merchandisePaise,
            'dealDiscountPaise' => $dealDiscountPaise,
            'couponDiscountPaise' => $couponDiscountPaise,
            'merchandiseNetPaise' => $merchandiseNetPaise,
            'deliveryPaise' => $deliveryPaise,
            'deliveryConfigured' => $deliveryConfigured,
            'payablePaise' => $merchandiseNetPaise + $deliveryPaise,
            'minimumPaise' => $minimumPaise,
            'belowMinimum' => $belowMinimum,
            'remainingToMinimumPaise' => (int) ($promo['remaining_to_minimum_paise'] ?? max(0, $minimumPaise - $merchandiseNetPaise)),
            'storefrontCouponsEnabled' => $storefrontCouponsEnabled,
            'availableAutomaticOffers' => $availableAutomaticOffers,
            'appliedCoupon' => $appliedCoupon,
            'enteredCouponApplied' => (bool) ($promo['entered_coupon_applied'] ?? false),
            'selectionExplanation' => $promo['selection_explanation'] ?? null,
            'couponApplicationMessage' => $promo['application_message'] ?? null,
            'appliedRateMode' => $promo['applied_rate_mode'] ?? null,
            'appliedRateBps' => $promo['applied_rate_bps'] ?? null,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Checkout — '.brand()->name(),
            'description' => 'Complete your farm-fresh vegetable basket order with '.brand()->name().'.',
            'bodyClass' => 'page-body page-checkout',
            'styles' => $styles,
            'robots' => 'noindex',
        ]);
    }
}
