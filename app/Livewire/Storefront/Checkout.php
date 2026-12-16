<?php

namespace App\Livewire\Storefront;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\User;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\OrderPaymentService;
use App\Services\StorefrontCheckoutService;
use App\Services\StorefrontPaymentService;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

class Checkout extends Component
{
    public int $customerAddressId = 0;

    public string $scheduledDeliveryDate = '';

    public string $deliverySlot = 'morning';

    public string $deliveryInstructions = '';

    public string $paymentMethod = 'upi';

    public string $idempotencyKey = '';

    public bool $awaitingGateway = false;

    public string $razorpayOrderId = '';

    public string $razorpayKeyId = '';

    public string $placedOrderCode = '';

    public string $paymentMessage = '';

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

    public function updatedScheduledDeliveryDate(): void
    {
        if (DeliverySlot::tryFrom($this->deliverySlot) === null) {
            $this->deliverySlot = DeliverySlot::Morning->value;
        }
    }

    public function updatedCustomerAddressId(): void
    {
        if (DeliverySlot::tryFrom($this->deliverySlot) === null) {
            $this->deliverySlot = DeliverySlot::Morning->value;
        }
    }

    public function selectDeliverySlot(string $slot): void
    {
        if (DeliverySlot::tryFrom($slot) === null) {
            return;
        }

        $this->deliverySlot = $slot;
        $this->resetErrorBag('deliverySlot');
    }

    public function placeOrder(
        StorefrontCheckoutService $checkout,
        OrderPaymentService $payments,
        PaymentGatewayInterface $gateway,
    ): void {
        $user = Auth::user();
        if ($user === null || $user->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.checkout')]), navigate: false);

            return;
        }

        $this->paymentMessage = '';

        $this->validate([
            'customerAddressId' => ['required', 'integer', 'min:1'],
            'scheduledDeliveryDate' => ['required', 'date'],
            'deliverySlot' => ['required', Rule::in(array_keys(DeliverySlot::options()))],
            'deliveryInstructions' => ['nullable', 'string', 'max:500'],
            'paymentMethod' => ['required', Rule::in(array_keys(OrderPaymentMethod::options()))],
        ]);

        // Reopening the already-initiated Razorpay attempt (idempotent place + pay key).
        if ($this->awaitingGateway && $this->razorpayOrderId !== '' && $this->placedOrderCode !== '') {
            $existing = Order::query()
                ->where('order_code', $this->placedOrderCode)
                ->where('customer_profile_id', $user->customerProfile->id)
                ->first();

            if ($existing !== null) {
                $this->openRazorpayCheckoutModal($user, $existing);
            }

            return;
        }

        $order = $checkout->placeStorefrontOrder($user, [
            'customer_address_id' => $this->customerAddressId,
            'scheduled_delivery_date' => $this->scheduledDeliveryDate,
            'delivery_slot' => $this->deliverySlot,
            'delivery_instructions' => $this->deliveryInstructions,
            'idempotency_key' => $this->idempotencyKey,
        ]);

        $method = OrderPaymentMethod::from($this->paymentMethod);

        if ($gateway->isSandbox()) {
            $payments->processOwnedCheckoutPayment(
                $user,
                $order,
                $method,
                'pay-'.$this->idempotencyKey,
            );

            $this->redirect(route('storefront.order-confirmation', ['order' => $order->order_code]), navigate: false);

            return;
        }

        $started = app(StorefrontPaymentService::class)->initiate(
            $user,
            $order,
            $method,
            'pay-'.$this->idempotencyKey,
        );

        $this->placedOrderCode = $order->order_code;
        $this->razorpayOrderId = (string) $started['attempt']->razorpay_order_id;
        $this->razorpayKeyId = $started['key_id'];
        $this->awaitingGateway = true;

        $this->openRazorpayCheckoutModal($user, $order->loadMissing('customerAddress'));
    }

    public function confirmRazorpayPayment(string $razorpayPaymentId, string $signature): void
    {
        $user = Auth::user();
        if ($user === null || $this->placedOrderCode === '' || $this->razorpayOrderId === '') {
            return;
        }

        $this->paymentMessage = '';

        $order = Order::query()
            ->where('order_code', $this->placedOrderCode)
            ->where('customer_profile_id', $user->customerProfile?->id)
            ->firstOrFail();

        try {
            app(StorefrontPaymentService::class)->confirmSignature(
                $user,
                $order,
                $this->razorpayOrderId,
                $razorpayPaymentId,
                $signature,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->paymentMessage = 'We could not verify that payment. If money was deducted, it will be reconciled automatically. You can try Pay with Razorpay again.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        $this->redirect(route('storefront.order-confirmation', ['order' => $order->order_code]), navigate: false);
    }

    public function paymentDismissed(): void
    {
        $this->paymentMessage = 'Payment was cancelled. Your unpaid order is saved — click Place Order & Pay again to resume.';
    }

    /**
     * @param  User  $user
     */
    private function openRazorpayCheckoutModal($user, Order $order): void
    {
        $profile = $user->customerProfile;
        $addressPhone = $order->customerAddress?->recipient_mobile
            ?? (is_array($order->delivery_address_snapshot) ? ($order->delivery_address_snapshot['phone'] ?? null) : null);

        $payload = [
            'keyId' => $this->razorpayKeyId,
            'orderId' => $this->razorpayOrderId,
            'amount' => (int) $order->payable_amount_paise,
            'currency' => 'INR',
            'orderCode' => $order->order_code,
            'name' => (string) ($order->customerAddress?->recipient_name ?? $user->name ?? ''),
            'email' => (string) ($user->email ?? ''),
            'contact' => (string) ($addressPhone ?? $profile?->alternate_mobile_number ?? ''),
            'method' => $this->paymentMethod,
        ];

        // Prefer direct JS invocation over Livewire events (more reliable across Livewire versions).
        $this->js('window.naatiOpenRazorpayCheckout('.Js::from($payload).')');
    }

    public function render(CartService $carts, CartGiftService $gifts): View
    {
        $user = Auth::user();
        $summary = $user !== null ? $carts->summarizeForUser($user) : null;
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

        $merchandisePaise = (int) ($summary['purchasable_subtotal_paise'] ?? 0);
        $minimumPaise = (int) ($summary['minimum_order_value_paise'] ?? 0);
        $giftPanel = $user !== null
            ? $gifts->presentForUser($user, $merchandisePaise)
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

        return view('storefrontend.pages.checkout', [
            'summary' => $summary,
            'addresses' => $addresses,
            'selectedAddress' => $selected,
            'giftClaims' => collect($giftPanel['claims'] ?? [])->where('status', 'claimed')->values(),
            'dates' => $dates,
            'availableDeliverySlots' => $availableDeliverySlots,
            'paymentMethods' => OrderPaymentMethod::options(),
            'merchandisePaise' => $merchandisePaise,
            'deliveryPaise' => $deliveryPaise,
            'deliveryConfigured' => $deliveryConfigured,
            'payablePaise' => $merchandisePaise + $deliveryPaise,
            'minimumPaise' => $minimumPaise,
            'belowMinimum' => $merchandisePaise < $minimumPaise,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Checkout — '.brand()->name(),
            'description' => 'Complete your farm-fresh vegetable basket order with '.brand()->name().'.',
            'bodyClass' => 'page-body page-checkout',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'checkout-pages',
            ],
            'robots' => 'noindex',
        ]);
    }
}
