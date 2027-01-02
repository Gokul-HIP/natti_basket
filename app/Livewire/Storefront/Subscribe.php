<?php

namespace App\Livewire\Storefront;

use App\Models\CustomerAddress;
use App\Models\Subscription;
use App\Models\SubscriptionSlot;
use App\Services\SubscriptionLifecycleService;
use App\Services\SubscriptionPriceCalculator;
use App\Services\SubscriptionSettings;
use App\Services\SubscriptionStartDateResolver;
use App\Support\ServiceabilityQuery;
use App\Support\Time12h;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class Subscribe extends Component
{
    public string $customerName = '';

    public int $customerAddressId = 0;

    public int $deliverySlotId = 0;

    public int $members = 1;

    public string $startChoice = SubscriptionStartDateResolver::CHOICE_TOMORROW;

    public bool $autoRenew = false;

    public string $razorpayOrderId = '';

    public string $razorpayKeyId = '';

    public string $paymentMessage = '';

    public bool $awaitingGateway = false;

    public int $returnedAddressId = 0;

    public bool $returnedAddressServiceable = false;

    public function mount(SubscriptionLifecycleService $lifecycle, SubscriptionStartDateResolver $startDates): void
    {
        if (! SubscriptionSettings::isAvailableForCustomers()) {
            return;
        }

        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.subscribe')]), navigate: false);

            return;
        }

        $this->customerName = (string) ($user->name ?? '');

        if ($user->customerProfile !== null) {
            $ownedAddresses = CustomerAddress::query()
                ->with('serviceArea')
                ->where('customer_profile_id', $user->customerProfile->id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get();

            $requestedAddressId = (int) request()->query('address_id', 0);
            if ($requestedAddressId > 0) {
                $matched = $ownedAddresses->firstWhere('id', $requestedAddressId);
                if ($matched !== null) {
                    $this->returnedAddressId = (int) $matched->id;
                    $this->returnedAddressServiceable = ServiceabilityQuery::isServiceAreaServiceable($matched->serviceArea);
                    if ($this->returnedAddressServiceable) {
                        $this->customerAddressId = (int) $matched->id;
                    }
                }
            }

            if ($this->customerAddressId === 0) {
                $defaultAddr = $ownedAddresses
                    ->first(fn (CustomerAddress $a): bool => ServiceabilityQuery::isServiceAreaServiceable($a->serviceArea));

                if ($defaultAddr !== null) {
                    $this->customerAddressId = (int) $defaultAddr->id;
                }
            }
        }

        $firstSlot = SubscriptionSlot::query()
            ->where('is_active', true)
            ->whereNotNull('order_slot')
            ->orderBy('sort_order')
            ->orderBy('starts_at')
            ->get()
            ->first(fn (SubscriptionSlot $slot): bool => ! $lifecycle->isSlotFull($slot));

        if ($firstSlot !== null) {
            $this->deliverySlotId = (int) $firstSlot->id;
        }

        if (! $startDates->canStartTomorrow()) {
            $this->startChoice = SubscriptionStartDateResolver::CHOICE_NEXT_WEEK;
        }
    }

    /**
     * Recompute everything server-side, create or reuse the user's pending_payment subscription,
     * create a Razorpay order for total_amount_paise, and open the Razorpay checkout modal.
     */
    public function startPayment(SubscriptionLifecycleService $lifecycle): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.subscribe')]), navigate: false);

            return;
        }

        if (! SubscriptionSettings::isAvailableForCustomers()) {
            $this->paymentMessage = 'Subscriptions are not available right now.';
            $this->addError('subscription', $this->paymentMessage);

            return;
        }

        $this->paymentMessage = '';
        $this->resetErrorBag();

        try {
            $validated = $this->validate([
                'customerName' => ['required', 'string', 'max:120'],
                'customerAddressId' => ['required', 'integer', 'min:1'],
                'deliverySlotId' => ['required', 'integer', 'min:1'],
                'members' => ['required', 'integer', 'min:1', 'max:'.SubscriptionSettings::MAX_MEMBERS],
                'startChoice' => ['required', 'in:tomorrow,next_week'],
                'autoRenew' => ['boolean'],
            ], [
                'customerName.required' => 'Please enter your full name.',
                'customerAddressId.required' => 'Please add or select a delivery address.',
                'customerAddressId.min' => 'Please add or select a delivery address.',
                'deliverySlotId.required' => 'Please choose a delivery time.',
                'deliverySlotId.min' => 'Please choose a delivery time.',
            ]);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            foreach ($errors as $key => $messages) {
                $this->addError($key, $messages[0] ?? 'Please check this field.');
            }
            $this->paymentMessage = (string) (collect($errors)->flatten()->first() ?? 'Please complete all required steps.');
            $firstStep = match (true) {
                isset($errors['customerName']) => 1,
                isset($errors['customerAddressId']) => 2,
                isset($errors['deliverySlotId']) => 3,
                isset($errors['members']) => 4,
                isset($errors['startChoice']) => 5,
                default => 1,
            };
            $this->dispatch('subscribe-validation-failed', step: $firstStep);

            return;
        }

        try {
            $subscription = $lifecycle->createOrReusePending($user, [
                'customer_name' => $validated['customerName'],
                'customer_phone' => (string) ($user->mobile_number ?? ''),
                'customer_address_id' => (int) $validated['customerAddressId'],
                'delivery_slot_id' => (int) $validated['deliverySlotId'],
                'members' => (int) $validated['members'],
                'start_choice' => $validated['startChoice'],
                'auto_renew' => (bool) $validated['autoRenew'],
            ]);

            $order = $lifecycle->createRazorpayOrder($subscription);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0] ?? 'Validation failed.');
            }
            $this->paymentMessage = (string) (collect($e->errors())->flatten()->first() ?? 'Payment could not be started. Please try again.');
            $firstStep = match (true) {
                isset($e->errors()['customer_address_id']) => 2,
                isset($e->errors()['delivery_slot_id']) => 3,
                isset($e->errors()['members']) => 4,
                isset($e->errors()['start_date']) => 5,
                default => 2,
            };
            $this->dispatch('subscribe-validation-failed', step: $firstStep);

            return;
        } catch (Throwable $e) {
            report($e);
            $this->paymentMessage = 'Payment could not be started. Please try again.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        if (trim($order['keyId']) === '') {
            $this->awaitingGateway = false;
            $this->paymentMessage = 'Online payment is not available right now. Please contact support.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        if (trim($order['orderId']) === '') {
            $this->awaitingGateway = false;
            $this->paymentMessage = 'Payment could not be started. Please try again.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        $this->razorpayOrderId = $order['orderId'];
        $this->razorpayKeyId = $order['keyId'];
        $this->awaitingGateway = true;

        $payload = [
            'keyId' => $order['keyId'],
            'orderId' => $order['orderId'],
            'amount' => $order['amount'],
            'currency' => 'INR',
            'orderCode' => 'SUB-'.$subscription->id,
            'name' => (string) $subscription->customer_name,
            'email' => (string) ($user->email ?? ''),
            'contact' => (string) ($subscription->customer_phone ?? ''),
            'method' => 'upi',
        ];

        $this->dispatch('open-subscription-razorpay', payload: $payload);
        $this->js('if (typeof window.naatiOpenSubscriptionRazorpay === "function") { window.naatiOpenSubscriptionRazorpay('.Js::from($payload).'); } else { console.error("Razorpay helper not loaded on /subscribe"); }');
    }

    public function confirmRazorpayPayment(string $razorpayPaymentId, string $signature, SubscriptionLifecycleService $lifecycle): void
    {
        $user = Auth::user();
        if ($user === null || $this->razorpayOrderId === '') {
            return;
        }

        $this->paymentMessage = '';

        try {
            $subscription = $lifecycle->verifyAndActivateSignature(
                $user,
                $this->razorpayOrderId,
                $razorpayPaymentId,
                $signature,
            );
        } catch (ValidationException $e) {
            $this->awaitingGateway = false;
            $this->paymentMessage = collect($e->errors())->flatten()->first() ?? 'Payment verification failed.';
            $this->addError('payment', $this->paymentMessage);

            return;
        } catch (Throwable $e) {
            report($e);
            $this->awaitingGateway = false;
            $this->paymentMessage = 'We could not verify that payment. If money was deducted, it will be reconciled automatically.';
            $this->addError('payment', $this->paymentMessage);

            return;
        }

        session()->put('storefront.confirmed_subscription_id', $subscription->id);
        $this->redirect(route('storefront.subscription-confirmed'), navigate: false);
    }

    public function paymentDismissed(): void
    {
        $this->awaitingGateway = false;
        $this->paymentMessage = 'Payment was not completed. Your choices are saved — you can retry whenever you are ready.';
    }

    public function render(
        SubscriptionLifecycleService $lifecycle,
        SubscriptionPriceCalculator $calculator,
        SubscriptionStartDateResolver $startDates,
    ): View {
        $available = SubscriptionSettings::isAvailableForCustomers();
        $user = Auth::user();
        $existingLive = ($available && $user !== null) ? $lifecycle->activeLiveFor($user) : null;

        $addresses = collect();
        if ($user?->customerProfile !== null) {
            $addresses = CustomerAddress::query()
                ->with(['serviceArea', 'areaRecord'])
                ->where('customer_profile_id', $user->customerProfile->id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get()
                ->map(function (CustomerAddress $address): array {
                    $serviceable = ServiceabilityQuery::isServiceAreaServiceable($address->serviceArea);

                    return [
                        'id' => (int) $address->id,
                        'label' => (string) ($address->label ?: 'Home'),
                        'recipient_name' => (string) $address->recipient_name,
                        'line_1' => (string) $address->address_line_1,
                        'area' => (string) ($address->areaRecord?->name ?? $address->area ?? ''),
                        'city' => (string) $address->city,
                        'pincode' => (string) $address->pincode,
                        'serviceable' => $serviceable,
                    ];
                });
        }

        $slots = collect();
        if ($available) {
            $slots = SubscriptionSlot::query()
                ->where('is_active', true)
                ->whereNotNull('order_slot')
                ->orderBy('sort_order')
                ->orderBy('starts_at')
                ->get()
                ->map(function (SubscriptionSlot $slot) use ($lifecycle): array {
                    $isFull = $lifecycle->isSlotFull($slot);

                    return [
                        'id' => (int) $slot->id,
                        'name' => (string) $slot->name,
                        'order_slot' => (string) $slot->order_slot,
                        'window' => $slot->displayWindow(),
                        'is_full' => $isFull,
                    ];
                });
        }

        $now = CarbonImmutable::now('Asia/Kolkata');
        $canStartTomorrow = $available ? $startDates->canStartTomorrow($now) : false;
        $tomorrowDate = $now->startOfDay()->addDay();
        $nextWeekDate = $available ? $startDates->resolve('next_week', $now) : $now->startOfDay()->addWeek();
        $sameDayCutoffRaw = SubscriptionSettings::sameDayCutoffTime();
        $sameDayCutoff = $sameDayCutoffRaw !== null ? Time12h::format($sameDayCutoffRaw) : null;
        $noticeCutoff = Time12h::format(SubscriptionSettings::noticeCutoffTime());

        $quote = null;
        if ($available) {
            try {
                $quote = $calculator->quote(max(1, min(SubscriptionSettings::MAX_MEMBERS, $this->members)));
            } catch (ValidationException) {
                $quote = null;
            }
        }

        return view('storefrontend.pages.subscribe', [
            'available' => $available,
            'existingLive' => $existingLive,
            'profileUser' => $user,
            'addresses' => $addresses,
            'deliverySlots' => $slots,
            'quote' => $quote,
            'maxMembers' => SubscriptionSettings::MAX_MEMBERS,
            'planDays' => SubscriptionSettings::planDays(),
            'canStartTomorrow' => $canStartTomorrow,
            'tomorrowLabel' => $tomorrowDate->format('D j M'),
            'nextWeekLabel' => $nextWeekDate->format('D j M'),
            'sameDayCutoff' => $sameDayCutoff,
            'noticeCutoff' => $noticeCutoff,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Daily Subscription — '.brand()->name(),
            'description' => 'Subscribe to daily farm-fresh vegetables delivered to your doorstep.',
            'bodyClass' => 'page-body page-subscribe',
            'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'subscribe'],
            'robots' => 'noindex',
        ]);
    }
}
