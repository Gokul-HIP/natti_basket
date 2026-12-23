<?php

namespace App\Livewire\Webview;

use App\Enums\CartGiftClaimStatus;
use App\Enums\DeliverySlot;
use App\Livewire\Concerns\InteractsWithReferralCode;
use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Models\User;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\OrderCashbackService;
use App\Services\StorefrontCartPromotionService;
use App\Services\WalletCheckoutPolicy;
use App\Services\WebviewCheckoutPaymentService;
use App\Services\WhatsappOrderLinkService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

/**
 * Webview checkout: address selection, delivery date/slot selection using the existing
 * tomorrow+6-days IST rule, server-calculated totals, and (Stage W3) Razorpay payment.
 * Orders are created only after verified payment, by the shared storefront payment pipeline.
 */
class Checkout extends Component
{
    use InteractsWithReferralCode;
    use InteractsWithWebview;

    public int $customerAddressId = 0;

    public string $scheduledDeliveryDate = '';

    public string $deliverySlot = 'morning';

    public string $deliveryInstructions = '';

    public string $couponCodeInput = '';

    public string $couponMessage = '';

    public string $paymentMessage = '';

    public bool $useWallet = false;

    protected function referralCustomer(): ?User
    {
        return $this->webviewUser();
    }

    public function mount(): void
    {
        $user = $this->webviewUser();

        $allowedDates = collect($this->upcomingDeliveryDates())->pluck('iso')->all();
        $storedDate = (string) session(WhatsappOrderLinkService::SESSION_CHECKOUT_DATE_KEY, '');
        $this->scheduledDeliveryDate = in_array($storedDate, $allowedDates, true)
            ? $storedDate
            : ($allowedDates[0] ?? Carbon::now('Asia/Kolkata')->startOfDay()->addDay()->toDateString());

        // Same slot list as the storefront; keep the remembered slot if still offered, else preselect the first.
        $storedSlot = (string) session(WhatsappOrderLinkService::SESSION_CHECKOUT_SLOT_KEY, '');
        $offered = collect(DeliverySlot::checkoutOptions())->pluck('value')->all();
        $this->deliverySlot = in_array($storedSlot, $offered, true) ? $storedSlot : (string) ($offered[0] ?? '');

        $this->deliveryInstructions = (string) session(WhatsappOrderLinkService::SESSION_CHECKOUT_INSTRUCTIONS_KEY, '');

        $selectedAddress = $this->resolveSelectedAddress($user, $this->customerAddressId > 0 ? $this->customerAddressId : null);
        $this->customerAddressId = (int) ($selectedAddress?->id ?? 0);
    }

    public function selectAddress(int $addressId): void
    {
        $user = $this->webviewUser();
        $owned = $this->activeCustomerAddresses($user)->firstWhere('id', $addressId);

        if ($owned === null) {
            $this->addError('customerAddressId', 'You are not allowed to select that address.');

            return;
        }

        $this->customerAddressId = $owned->id;
        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, $owned->id);
        $this->resetErrorBag('customerAddressId');

        // Closes the sheet (JS) and refreshes the header address pill (HeaderAddress component).
        $this->dispatch('webview-address-selected');
    }

    public function selectDeliveryDate(string $isoDate): void
    {
        $allowedDates = collect($this->upcomingDeliveryDates())->pluck('iso')->all();

        if (! in_array($isoDate, $allowedDates, true)) {
            $this->addError('scheduledDeliveryDate', 'Select an upcoming delivery date.');

            return;
        }

        $this->scheduledDeliveryDate = $isoDate;
        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_DATE_KEY, $isoDate);
        $this->resetErrorBag('scheduledDeliveryDate');
    }

    public function selectDeliverySlot(string $slot): void
    {
        $resolved = DeliverySlot::tryFrom($slot);

        if ($resolved === null) {
            return;
        }

        $this->deliverySlot = $resolved->value;
        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_SLOT_KEY, $resolved->value);
        $this->resetErrorBag('deliverySlot');
    }

    public function updatedDeliveryInstructions(string $value): void
    {
        $this->deliveryInstructions = mb_substr($value, 0, 500);
        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_INSTRUCTIONS_KEY, $this->deliveryInstructions);
    }

    public function applyCoupon(StorefrontCartPromotionService $promotions): void
    {
        $user = $this->webviewUser();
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

        $this->selectCouponCode($user, $promotions, $nextCode, fromAutomaticOffer: false);
    }

    /**
     * "Use" on an available offer. Same rules and wording as the storefront checkout.
     */
    public function useAutomaticOffer(string $code, StorefrontCartPromotionService $promotions): void
    {
        $user = $this->webviewUser();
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

        if (strtoupper((string) session(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY, '')) === $nextCode) {
            $this->couponMessage = 'Offer already applied.';

            return;
        }

        $this->selectCouponCode($user, $promotions, $nextCode, fromAutomaticOffer: true);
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

        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY, $winner->code);
        $this->couponCodeInput = $fromAutomaticOffer ? '' : (string) $winner->code;

        $this->couponMessage = (! $priced['entered_coupon_applied'] && ! $fromAutomaticOffer)
            ? 'A better automatic offer is applied instead of '.$nextCode.'.'
            : (string) ($priced['application_message'] ?? ('Coupon '.$winner->code.' applied.'));
    }

    public function removeCoupon(): void
    {
        session()->forget(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY);
        $this->couponCodeInput = '';
        $this->couponMessage = 'Coupon removed.';
        $this->resetErrorBag('couponCodeInput');
    }

    /**
     * Re-validates everything on the server, then creates or reuses the single payment attempt for this
     * exact basket and opens Razorpay Checkout for the server-created Razorpay order. No order exists yet.
     */
    public function startPayment(
        WebviewCheckoutPaymentService $payments,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
    ): void {
        $user = $this->webviewUser();
        $this->paymentMessage = '';
        $this->resetErrorBag();

        $address = $this->resolveSelectedAddress($user, $this->customerAddressId > 0 ? $this->customerAddressId : null);

        if ($address === null) {
            $this->addError('customerAddressId', 'Add a delivery address to continue.');

            return;
        }

        if (! $address->isServiceable()) {
            $this->addError('customerAddressId', 'This address is not currently serviceable. Please choose or add a serviceable address.');

            return;
        }

        $allowedDates = collect($this->upcomingDeliveryDates())->pluck('iso')->all();

        if (! in_array($this->scheduledDeliveryDate, $allowedDates, true)) {
            $this->addError('scheduledDeliveryDate', 'Select an upcoming delivery date.');

            return;
        }

        if (! $this->isOfferedDeliverySlot($this->deliverySlot)) {
            $this->addError('deliverySlot', 'Choose a delivery slot.');

            return;
        }

        $totals = $this->computeWebviewTotals($user, $carts, $promotions, $address);

        // The applied coupon stopped being valid: it was removed and totals recomputed. Do not charge the
        // new total silently — show why and let the customer review before paying again.
        if ($totals['coupon_removed_message'] !== '') {
            session()->forget(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_NOTICE_KEY);
            $this->couponCodeInput = '';
            $this->couponMessage = $totals['coupon_removed_message'].' It was removed — please review your total.';
            $this->paymentMessage = $this->couponMessage;

            return;
        }

        try {
            $started = $payments->start($user, [
                'customer_address_id' => $address->id,
                'scheduled_delivery_date' => $this->scheduledDeliveryDate,
                'delivery_slot' => $this->deliverySlot,
                'delivery_instructions' => mb_substr($this->deliveryInstructions, 0, 500),
                'coupon_code' => $totals['applied_coupon_code'] !== '' ? $totals['applied_coupon_code'] : null,
                'use_wallet' => $this->useWallet,
            ]);
        } catch (ValidationException $exception) {
            $this->mapPaymentErrors($exception);

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->paymentMessage = 'Unable to start the payment. Please try again.';

            return;
        }

        $attempt = $started['attempt'];

        // The wallet covers everything: there is no Razorpay step, so finish through the same locked finalize.
        if ((int) $attempt->amount_paise === 0) {
            $result = $payments->completeWithWallet($user, $attempt);

            if ($result['status'] === WebviewCheckoutPaymentService::STATUS_CONFIRMED && $result['attempt'] !== null) {
                $this->redirect(route('whatsapp.webview.order-confirmation', [
                    'publicReference' => $result['attempt']->public_reference,
                ]), navigate: false);

                return;
            }

            $message = (string) ($result['attempt']?->failure_message ?? '');
            $this->paymentMessage = $message !== '' ? $message : 'Wallet balance changed, please retry.';
            $this->addError('wallet', $this->paymentMessage);

            return;
        }

        $this->js('window.webviewOpenRazorpay('.Js::from([
            'keyId' => $started['key_id'],
            'orderId' => (string) $attempt->razorpay_order_id,
            'amount' => (int) $attempt->amount_paise,
            'currency' => 'INR',
            'reference' => $attempt->public_reference,
            'brand' => brand()->name(),
            'name' => (string) $address->recipient_name,
            // Razorpay prefill only: the customer's canonical +91XXXXXXXXXX (never trusted for verification).
            'contact' => $this->canonicalContact($user, (string) $address->recipient_mobile),
            'email' => (string) ($user->email ?? ''),
        ]).', $wire)');
    }

    /**
     * Razorpay success callback. The browser result is never trusted: the server verifies the signature,
     * fetches the payment from Razorpay, checks the amount and attempt ownership, then runs the shared
     * idempotent finalize.
     */
    public function confirmRazorpayPayment(
        WebviewCheckoutPaymentService $payments,
        string $razorpayPaymentId,
        string $razorpayOrderId,
        string $razorpaySignature,
    ): void {
        $user = $this->webviewUser();
        $this->paymentMessage = '';

        $result = $payments->confirmCallback($user, $razorpayOrderId, $razorpayPaymentId, $razorpaySignature);

        if ($result['status'] === WebviewCheckoutPaymentService::STATUS_REJECTED || $result['attempt'] === null) {
            $this->paymentMessage = 'We could not verify that payment. If money was deducted it will be refunded automatically. Your basket is unchanged.';

            return;
        }

        $this->redirect(route('whatsapp.webview.order-confirmation', [
            'publicReference' => $result['attempt']->public_reference,
        ]), navigate: false);
    }

    public function paymentDismissed(): void
    {
        $this->webviewUser();
        $this->paymentMessage = 'Payment was not completed. Your basket is unchanged — tap Pay to try again.';
    }

    public function paymentFailed(): void
    {
        $this->webviewUser();
        $this->paymentMessage = 'The payment did not go through. No order was placed and your basket is unchanged — tap Pay to try again.';
    }

    public function render(
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        CartGiftService $gifts,
        WalletCheckoutPolicy $walletPolicy,
    ): View {
        $user = $this->webviewUser();
        $addresses = $this->activeCustomerAddresses($user);
        $selectedAddress = $this->resolveSelectedAddress($user, $this->customerAddressId > 0 ? $this->customerAddressId : null, $addresses);
        $this->customerAddressId = (int) ($selectedAddress?->id ?? 0);

        $totals = $this->computeWebviewTotals($user, $carts, $promotions, $selectedAddress);
        $summary = $totals['summary'];

        $couponNotice = (string) session()->pull(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_NOTICE_KEY, '');
        if ($couponNotice !== '' && $totals['applied_coupon_code'] === '') {
            $this->couponCodeInput = '';
            $this->couponMessage = $couponNotice.' It was removed — please review your total.';
        }

        $giftPresentation = $gifts->presentForUser($user, (int) $summary['purchasable_subtotal_paise']);
        $claimedGifts = collect($giftPresentation['claims'] ?? [])
            ->filter(static fn (array $claim): bool => ($claim['status'] ?? '') === CartGiftClaimStatus::Claimed->value)
            ->values()
            ->all();

        $selectedServiceable = $selectedAddress !== null
            && $selectedAddress->isServiceable()
            && ($totals['delivery']['is_configured'] ?? false)
            && $totals['delivery']['amount_paise'] !== null;

        $walletSummary = $walletPolicy->summaryFor(
            $user,
            $this->useWallet && $totals['has_lines'] && $selectedServiceable,
            (int) $totals['grand_total_paise'],
        );
        if ($walletSummary['usable_paise'] <= 0) {
            $this->useWallet = false;
        }
        $walletBalancePaise = $walletSummary['balance_paise'];
        $walletAppliedPaise = $walletSummary['applied_paise'];

        $cashbackHint = $totals['has_lines']
            ? app(OrderCashbackService::class)->minimumHintFor($user, (int) $totals['merchandise_net_paise'])
            : null;

        $referralState = $this->referralCheckoutState();
        $styles = ['pages', 'checkout-pages'];
        if ($cashbackHint !== null) {
            $styles[] = 'cashback';
        }
        if ($referralState['state'] !== 'hidden') {
            $styles[] = 'referral';
        }

        return view('webview.pages.checkout', [
            'referralState' => $referralState,
            'referralMessage' => $this->referralMessage,
            'cashbackHint' => $cashbackHint,
            'walletSummary' => $walletSummary,
            'walletBalancePaise' => $walletBalancePaise,
            'walletAppliedPaise' => $walletAppliedPaise,
            'payableAfterWalletPaise' => max(0, (int) $totals['grand_total_paise'] - $walletAppliedPaise),
            'addresses' => $addresses,
            'selectedAddress' => $selectedAddress,
            'selectedServiceable' => $selectedServiceable,
            'dates' => $this->upcomingDeliveryDates(),
            // Not "slots": that name is reserved by Blade/Livewire layouts and rendered an empty list.
            'availableDeliverySlots' => DeliverySlot::checkoutOptions(),
            'hasDeliverySlot' => $this->isOfferedDeliverySlot($this->deliverySlot),
            'totals' => $totals,
            'summary' => $summary,
            'claimedGifts' => $claimedGifts,
            'couponsEnabled' => $promotions->storefrontCouponsEnabled(),
        ])->layout('webview.layouts.app', [
            'title' => 'Checkout — '.brand()->name(),
            'bodyClass' => 'page-checkout',
            'styles' => $styles,
            'showSearch' => false,
            'opensAddressSheet' => true,
            'scripts' => ['razorpay-checkout'],
            'showFooter' => true,
            'cartCount' => $totals['total_quantity'],
        ]);
    }

    private function canonicalContact(User $user, string $fallbackMobile): string
    {
        $normalizer = app(MobileNumberNormalizer::class);

        return $normalizer->canonical($user->mobile_number)
            ?? $normalizer->canonical($fallbackMobile)
            ?? '';
    }

    private function isOfferedDeliverySlot(string $slot): bool
    {
        return in_array($slot, array_column(DeliverySlot::checkoutOptions(), 'value'), true);
    }

    private function mapPaymentErrors(ValidationException $exception): void
    {
        $map = [
            'delivery_instructions' => 'deliveryInstructions',
            'customer_address_id' => 'customerAddressId',
            'delivery_slot' => 'deliverySlot',
            'scheduled_delivery_date' => 'scheduledDeliveryDate',
            'coupon' => 'couponCodeInput',
            'coupon_code' => 'couponCodeInput',
            'wallet' => 'wallet',
        ];

        foreach ($exception->errors() as $key => $messages) {
            $target = $map[$key] ?? 'payment';

            foreach ($messages as $message) {
                $this->addError($target, $message);

                if (in_array($target, ['payment', 'couponCodeInput', 'wallet'], true)) {
                    $this->paymentMessage = $message;
                }
            }
        }
    }

    /**
     * Same delivery-date rule as StorefrontCheckoutService / Storefront\Checkout:
     * 7 upcoming days starting tomorrow in Asia/Kolkata.
     *
     * @return list<array{iso: string, eyebrow: string, weekdayShort: string, dayNumber: string, monthShort: string, fullLabel: string}>
     */
    private function upcomingDeliveryDates(): array
    {
        $start = Carbon::now('Asia/Kolkata')->startOfDay()->addDay();
        $dates = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $start->copy()->addDays($i);
            $dates[] = [
                'iso' => $day->toDateString(),
                'eyebrow' => $i === 0 ? 'Tomorrow' : $day->format('D'),
                'weekdayShort' => $day->format('D'),
                'dayNumber' => $day->format('j'),
                'monthShort' => $day->format('M'),
                'fullLabel' => $day->format('l, j F Y'),
            ];
        }

        return $dates;
    }
}
