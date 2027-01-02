<?php

namespace App\Http\Controllers;

use App\Enums\AddressType;
use App\Enums\CartGiftClaimStatus;
use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderStatus;
use App\Enums\RegistrationSource;
use App\Enums\ServiceAreaMatchType;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\CashbackSettings;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\CustomerPortalService;
use App\Services\LastMinuteAdditionService;
use App\Services\OrderCashbackService;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use App\Services\StorefrontCartPromotionService;
use App\Services\StorefrontCatalogueService;
use App\Services\WalletCheckoutPolicy;
use App\Services\WalletService;
use App\Services\WebviewCheckoutPaymentService;
use App\Services\WeeklyBasketService;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Stateless WhatsApp /m/{token} controller.
 *
 * Pure Blade pages + lightweight JSON API endpoints under /m/{token}/api/*.
 * Every request is authenticated solely by ResolveWhatsAppCustomer middleware
 * (no session, no cookies, no Auth::login, no CSRF weakening on the main site).
 */
class WhatsAppMobileController extends Controller
{
    public const STATE_CONFIRMED = 'confirmed';

    public const STATE_PENDING = 'pending';

    public const STATE_REFUNDING = 'refunding';

    public const STATE_FAILED = 'failed';

    public const STATE_NOT_COMPLETED = 'not_completed';

    private const PENDING_WINDOW_MINUTES = 20;

    private const WALLET_PER_PAGE = 15;

    // -------------------------------------------------------------------------
    // Pages
    // -------------------------------------------------------------------------

    public function shop(
        Request $request,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        WeeklyBasketService $weeklyBaskets,
    ): View {
        $user = $this->customer($request);
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $totals = $this->computeTotals($user, $carts, $promotions, $this->resolveSelectedAddress($user, $this->queryAddressId($request)));
        $basketCards = $this->presentBasketCards($weeklyBaskets->presentForStorefront(), $weeklyBaskets, $carts, $user, $search);

        $qtyByPackageId = [];
        $lineIdByPackageId = [];
        foreach ($totals['summary']['lines'] ?? [] as $line) {
            $pkgId = $line['product_package_id'] ?? null;
            if (is_numeric($pkgId)) {
                $qtyByPackageId[(int) $pkgId] = (int) ($line['quantity'] ?? 0);
                $lineIdByPackageId[(int) $pkgId] = (int) ($line['id'] ?? 0);
            }
        }

        $cards = $catalogue->listProducts(filter: 'all', categorySlug: null, search: $search, sort: 'featured');
        $productIds = $cards->pluck('productId')->filter()->map(static fn ($id): int => (int) $id)->values()->all();
        $models = $productIds === []
            ? collect()
            : Product::query()
                ->publishable()
                ->whereIn('id', $productIds)
                ->with(['packages', 'storeInventories', 'category', 'primaryImage'])
                ->get()
                ->keyBy('id');

        $fallbackImg = asset('webview/images/hero-basket.jpg');

        $enrichedCards = $cards->map(function (array $card) use ($models, $carts, $qtyByPackageId, $lineIdByPackageId, $catalogue, $fallbackImg): ?array {
            $productId = (int) ($card['productId'] ?? 0);
            /** @var ?Product $product */
            $product = $models->get($productId);
            if ($product === null) {
                return null;
            }

            $packs = [];
            foreach ($card['packs'] ?? [] as $pack) {
                if (! is_numeric($pack['id'] ?? null)) {
                    continue;
                }
                $packageId = (int) $pack['id'];
                $packageModel = $product->packages->firstWhere('id', $packageId);
                if ($packageModel === null) {
                    continue;
                }
                $maxUnits = $carts->maxPurchasableUnitsFor($product, $packageModel);
                $pack['id'] = $packageId;
                $pack['maxUnits'] = $maxUnits;
                $pack['inStock'] = $maxUnits >= 1;
                $pack['qty'] = $qtyByPackageId[$packageId] ?? 0;
                $pack['cartLineId'] = $lineIdByPackageId[$packageId] ?? null;
                $pack['priceFormatted'] = self::formatPaise((int) $pack['selling_price_paise']);
                $mrpPaise = ((int) $pack['actual_price_paise'] > (int) $pack['selling_price_paise'])
                    ? (int) $pack['actual_price_paise']
                    : (((bool) ($pack['isDeal'] ?? false) && (int) ($pack['regular_selling_price_paise'] > (int) $pack['selling_price_paise']))
                        ? (int) $pack['regular_selling_price_paise']
                        : null);
                $pack['mrpFormatted'] = $mrpPaise !== null ? self::formatPaise($mrpPaise) : null;
                $packs[] = $pack;
            }

            $selectedPack = collect($packs)->first(static fn (array $p): bool => ($p['qty'] ?? 0) > 0)
                ?? collect($packs)->first(static fn (array $p): bool => ($p['isDefault'] ?? false) && ($p['inStock'] ?? false))
                ?? collect($packs)->firstWhere('inStock', true)
                ?? collect($packs)->firstWhere('isDefault', true)
                ?? ($packs[0] ?? null);

            $card['img'] = $catalogue->publicImageUrl($product->primaryImage?->path) ?? $fallbackImg;
            $card['packs'] = $packs;
            $card['selectedPack'] = $selectedPack;
            $card['inStock'] = $selectedPack !== null && (bool) ($selectedPack['inStock'] ?? false);

            return $card;
        })->filter()->values();

        $categoryOrder = Category::query()
            ->active()
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get(['id', 'name', 'slug']);

        $groupedBySlug = $enrichedCards->groupBy(static fn (array $card): string => (string) ($card['categorySlug'] ?? 'other'));
        $sections = [];

        foreach ($categoryOrder as $cat) {
            $items = $groupedBySlug->pull($cat->slug);
            if ($items !== null && $items->isNotEmpty()) {
                $sections[] = ['slug' => $cat->slug, 'name' => $cat->name, 'items' => $items->values()->all()];
            }
        }
        foreach ($groupedBySlug as $slug => $items) {
            if ($items->isNotEmpty()) {
                $first = $items->first();
                $sections[] = ['slug' => (string) $slug, 'name' => (string) ($first['categoryName'] ?? 'Fresh Produce'), 'items' => $items->values()->all()];
            }
        }

        return view('whatsapp-m.shop', $this->viewBase($request, $user, [
            'title' => brand()->name().' — Fresh vegetables',
            'bodyClass' => 'page-home',
            'styles' => ['shop-pages'],
            'showSearch' => true,
            'searchQuery' => $search,
            'showFooter' => false,
            'cartCount' => $totals['total_quantity'],
            'sections' => $sections,
            'basketCards' => $basketCards,
            'totals' => $totals,
            'search' => $search,
            'subBanner' => $this->buildHomeSubscriptionBanner($user),
        ]));
    }

    /**
     * Full /m search results page reusing the /m shop grid and product card steppers.
     */
    public function search(
        Request $request,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        WeeklyBasketService $weeklyBaskets,
    ): View|\Illuminate\Http\RedirectResponse {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return redirect()->route('whatsapp.m.home', [
                'token' => (string) $request->route('token', ''),
            ]);
        }

        return $this->shop($request, $catalogue, $carts, $promotions, $weeklyBaskets);
    }

    /**
     * Stateless /m live search suggestions API reusing StorefrontSearchService.
     */
    public function searchSuggest(
        Request $request,
        StorefrontCatalogueService $catalogue,
        \App\Services\StorefrontSearchService $search,
    ): JsonResponse {
        $raw = mb_substr(trim((string) $request->query('q', '')), 0, 64);

        if (mb_strlen($raw) < 2) {
            return response()->json([
                'data' => [],
                'query' => $raw,
                'suggestion' => null,
                'fuzzy' => false,
            ]);
        }

        $token = (string) $request->route('token', '');
        $result = $search->searchProducts($raw, 8);

        $data = $result['products']
            ->map(fn (Product $product): array => $search->suggestPayload(
                $product,
                $catalogue,
                mUrl('search', $token).'?q='.rawurlencode($product->name),
            ))
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
            'query' => $raw,
            'suggestion' => $result['suggestion'],
            'fuzzy' => $result['fuzzy'],
        ]);
    }

    /**
     * Build the /m home Subscription banner state in at most 2 queries (1 for non-subscribers).
     *
     * @return array{mode: string, status?: string, status_label?: string, delivered?: int, plan_days?: int, next_label?: string, paused_until?: string}|null
     */
    private function buildHomeSubscriptionBanner(User $user): ?array
    {
        if (! \App\Services\SubscriptionSettings::isAvailableForCustomers()) {
            return null;
        }

        $today = \Carbon\CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $todayStr = $today->toDateString();

        $sub = \App\Models\Subscription::query()
            ->leftJoin('subscription_slots', 'subscription_slots.id', '=', 'subscriptions.delivery_slot_id')
            ->select('subscriptions.*', 'subscription_slots.name as slot_name_label')
            ->selectSub(
                \App\Models\SubscriptionDelivery::query()
                    ->select('delivery_date')
                    ->whereColumn('subscription_id', 'subscriptions.id')
                    ->where('status', \App\Enums\SubscriptionDeliveryStatus::Scheduled->value)
                    ->whereDate('delivery_date', '>=', $todayStr)
                    ->orderBy('delivery_date')
                    ->limit(1),
                'next_delivery_date',
            )
            ->withCount([
                'deliveries as delivered_count' => fn ($q) => $q->where('status', \App\Enums\SubscriptionDeliveryStatus::Delivered->value),
            ])
            ->with(['pauses' => fn ($q) => $q->whereIn('status', [
                \App\Enums\SubscriptionPauseStatus::Active->value,
                \App\Enums\SubscriptionPauseStatus::Scheduled->value,
            ])])
            ->where('subscriptions.user_id', $user->id)
            ->whereIn('subscriptions.status', [
                \App\Enums\SubscriptionStatus::Upcoming->value,
                \App\Enums\SubscriptionStatus::Active->value,
                \App\Enums\SubscriptionStatus::Paused->value,
                \App\Enums\SubscriptionStatus::PendingPayment->value,
            ])
            ->orderByRaw("CASE WHEN subscriptions.status = 'pending_payment' THEN 1 ELSE 0 END")
            ->orderByDesc('subscriptions.id')
            ->first();

        if ($sub === null) {
            return ['mode' => 'pitch'];
        }

        $status = app(\App\Services\SubscriptionStatusService::class)->effectiveStatus($sub, $today);

        if ($status === \App\Enums\SubscriptionStatus::PendingPayment) {
            return ['mode' => 'pending_payment'];
        }

        if ($status === \App\Enums\SubscriptionStatus::Completed || $status === \App\Enums\SubscriptionStatus::Cancelled) {
            return ['mode' => 'pitch'];
        }

        $nextLabel = null;
        if ($sub->next_delivery_date) {
            $nextDay = \Carbon\CarbonImmutable::parse((string) $sub->next_delivery_date, 'Asia/Kolkata')->startOfDay();
            $dayText = $nextDay->equalTo($today)
                ? 'Today'
                : ($nextDay->equalTo($today->addDay()) ? 'Tomorrow' : $nextDay->format('D j M'));
            $slotName = trim((string) ($sub->slot_name_label ?? ''));
            $nextLabel = $slotName !== '' ? "{$dayText}, {$slotName}" : $dayText;
        }

        $pausedUntil = null;
        if ($status === \App\Enums\SubscriptionStatus::Paused) {
            $activePause = $sub->pauses->first(fn ($p): bool => $p->from_date->toDateString() <= $todayStr && $p->to_date->toDateString() >= $todayStr);
            if ($activePause !== null) {
                $pausedUntil = $activePause->to_date->format('j M');
            }
        }

        return [
            'mode' => 'live',
            'status' => $status->value,
            'status_label' => $status->label(),
            'delivered' => (int) ($sub->delivered_count ?? 0),
            'plan_days' => (int) ($sub->plan_days ?? 0),
            'next_label' => $nextLabel,
            'paused_until' => $pausedUntil,
        ];
    }

    public function cart(
        Request $request,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        CartGiftService $gifts,
        LastMinuteAdditionService $lastMinute,
    ): View {
        $user = $this->customer($request);
        $selectedAddress = $this->resolveSelectedAddress($user, $this->queryAddressId($request));
        $couponCode = trim((string) $request->query('coupon', ''));
        $totals = $this->computeTotals($user, $carts, $promotions, $selectedAddress, $couponCode);
        $summary = $totals['summary'];

        $giftPresentation = $gifts->presentForUser($user, (int) $summary['purchasable_subtotal_paise']);
        $claimedGifts = collect($giftPresentation['claims'] ?? [])
            ->filter(static fn (array $claim): bool => ($claim['status'] ?? '') === CartGiftClaimStatus::Claimed->value)
            ->values()
            ->all();
        $excludeProductIds = collect($summary['lines'] ?? [])->pluck('product_id')->filter()->map(static fn ($id): int => (int) $id)->values()->all();
        $suggestions = $totals['has_lines'] ? $lastMinute->presentForCart($catalogue, $carts, $excludeProductIds) : [];

        $checkoutBlocked = ! $totals['has_lines']
            || $totals['below_minimum']
            || (bool) ($summary['has_unavailable'] ?? false)
            || (bool) ($giftPresentation['has_ineligible_claims'] ?? false);

        $cashbackHint = $totals['has_lines']
            ? app(OrderCashbackService::class)->minimumHintFor($user, (int) $totals['merchandise_net_paise'])
            : null;

        return view('whatsapp-m.cart', $this->viewBase($request, $user, [
            'title' => 'My Basket — '.brand()->name(),
            'bodyClass' => 'page-cart',
            'styles' => $cashbackHint !== null ? ['pages', 'shop-pages', 'cashback'] : ['pages', 'shop-pages'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $totals['total_quantity'],
            'totals' => $totals,
            'summary' => $summary,
            'gifts' => $giftPresentation,
            'claimedGifts' => $claimedGifts,
            'suggestions' => $suggestions,
            'checkoutBlocked' => $checkoutBlocked,
            'cashbackHint' => $cashbackHint,
        ]));
    }

    public function address(Request $request, CartService $carts, CustomerPortalService $portal): View
    {
        $user = $this->customer($request);
        $addresses = $portal->listOwnAddresses($user)->filter(static fn (CustomerAddress $a): bool => $a->is_active)->values();
        $fromCheckout = $request->query('from') === 'checkout';
        $editId = (int) $request->query('edit', 0);
        $editing = $editId > 0 ? $addresses->firstWhere('id', $editId) : null;
        $mode = ($editing !== null || $request->query('mode') === 'new' || $addresses->isEmpty()) ? 'form' : 'list';

        $cities = ServiceabilityQuery::serviceableCities()->get(['id', 'name'])->map(static fn ($c): array => ['id' => $c->id, 'name' => $c->name])->all();
        $defaultCityId = $editing !== null ? ($editing->serviceArea?->area?->city_id ?? $editing->city_id) : null;
        $defaultAreaId = $editing !== null ? ($editing->serviceArea?->area_id ?? $editing->area_id) : null;

        $areas = $defaultCityId
            ? ServiceabilityQuery::serviceableAreasForCity((int) $defaultCityId)->get(['id', 'name'])->map(static fn ($a): array => ['id' => $a->id, 'name' => $a->name])->all()
            : [];
        $serviceAreas = $defaultAreaId
            ? ServiceabilityQuery::serviceableServiceAreas((int) $defaultAreaId)->get(['id', 'pincode', 'area_id'])->map(static fn ($sa): array => ['id' => $sa->id, 'pincode' => $sa->pincode, 'label' => $sa->pincode])->all()
            : [];

        return view('whatsapp-m.address', $this->viewBase($request, $user, [
            'title' => 'Delivery Address — '.brand()->name(),
            'bodyClass' => 'page-address',
            'styles' => ['pages', 'checkout-pages'],
            'mapPicker' => true,
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
            'user' => $user,
            'addresses' => $addresses,
            'defaultAddress' => $addresses->firstWhere('is_default', true),
            'otherAddresses' => $addresses->where('is_default', false)->values(),
            'editing' => $editing,
            'mode' => $mode,
            'fromCheckout' => $fromCheckout,
            'cities' => $cities,
            'areas' => $areas,
            'serviceAreas' => $serviceAreas,
            'addressTypes' => AddressType::options(),
            'noServiceAreas' => $cities === [],
            'isWhatsappCustomer' => $this->hasOnlyWhatsappProfileName($user),
        ]));
    }

    public function checkout(
        Request $request,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        CartGiftService $gifts,
        WalletCheckoutPolicy $walletPolicy,
    ): View {
        $user = $this->customer($request);
        $addresses = $this->activeCustomerAddresses($user);
        $selectedAddress = $this->resolveSelectedAddress($user, $this->queryAddressId($request), $addresses);
        $couponCode = trim((string) $request->query('coupon', ''));

        $dates = $this->upcomingDeliveryDates();
        $allowedDates = array_column($dates, 'iso');
        $requestedDate = (string) $request->query('date', '');
        $scheduledDeliveryDate = in_array($requestedDate, $allowedDates, true)
            ? $requestedDate
            : ($allowedDates[0] ?? Carbon::now('Asia/Kolkata')->startOfDay()->addDay()->toDateString());

        $offeredSlots = DeliverySlot::checkoutOptions();
        $offeredValues = array_column($offeredSlots, 'value');
        $requestedSlot = (string) $request->query('slot', '');
        $deliverySlot = in_array($requestedSlot, $offeredValues, true) ? $requestedSlot : (string) ($offeredValues[0] ?? '');

        $deliveryInstructions = mb_substr((string) $request->query('instructions', ''), 0, 500);
        $useWallet = filter_var($request->query('use_wallet', false), FILTER_VALIDATE_BOOLEAN);

        $totals = $this->computeTotals($user, $carts, $promotions, $selectedAddress, $couponCode);
        $summary = $totals['summary'];

        $giftPresentation = $gifts->presentForUser($user, (int) $summary['purchasable_subtotal_paise']);
        $claimedGifts = collect($giftPresentation['claims'] ?? [])
            ->filter(static fn (array $claim): bool => ($claim['status'] ?? '') === CartGiftClaimStatus::Claimed->value)
            ->values()
            ->all();

        $selectedServiceable = $selectedAddress !== null
            && $selectedAddress->isServiceable()
            && ($totals['delivery']['is_configured'] ?? false)
            && $totals['delivery']['amount_paise'] !== null;

        $walletSummary = $walletPolicy->summaryFor($user, $useWallet && $totals['has_lines'] && $selectedServiceable, (int) $totals['grand_total_paise']);
        if ($walletSummary['usable_paise'] <= 0) {
            $useWallet = false;
        }

        $cashbackHint = $totals['has_lines']
            ? app(OrderCashbackService::class)->minimumHintFor($user, (int) $totals['merchandise_net_paise'])
            : null;

        $styles = ['pages', 'checkout-pages'];
        if ($cashbackHint !== null) {
            $styles[] = 'cashback';
        }

        return view('whatsapp-m.checkout', $this->viewBase($request, $user, [
            'title' => 'Checkout — '.brand()->name(),
            'bodyClass' => 'page-checkout',
            'styles' => $styles,
            'showSearch' => false,
            'opensAddressSheet' => true,
            'scripts' => ['razorpay-checkout'],
            'showFooter' => true,
            'cartCount' => $totals['total_quantity'],
            'addresses' => $addresses,
            'selectedAddress' => $selectedAddress,
            'selectedServiceable' => $selectedServiceable,
            'dates' => $dates,
            'scheduledDeliveryDate' => $scheduledDeliveryDate,
            'availableDeliverySlots' => $offeredSlots,
            'deliverySlot' => $deliverySlot,
            'deliveryInstructions' => $deliveryInstructions,
            'useWallet' => $useWallet,
            'walletSummary' => $walletSummary,
            'walletBalancePaise' => $walletSummary['balance_paise'],
            'walletAppliedPaise' => $walletSummary['applied_paise'],
            'payableAfterWalletPaise' => max(0, (int) $totals['grand_total_paise'] - (int) $walletSummary['applied_paise']),
            'cashbackHint' => $cashbackHint,
            'totals' => $totals,
            'summary' => $summary,
            'claimedGifts' => $claimedGifts,
            'couponsEnabled' => $promotions->storefrontCouponsEnabled(),
        ]));
    }

    public function wallet(
        Request $request,
        WalletService $wallets,
        CartService $carts,
        OrderCashbackService $cashback,
    ): View {
        $user = $this->customer($request);
        $filter = $this->normalizeWalletFilter((string) $request->query('filter', 'all'));
        $page = max(1, min(50, (int) $request->query('page', 1)));
        $ledger = $wallets->customerLedgerViewData($user, $filter, self::WALLET_PER_PAGE * $page);

        return view('whatsapp-m.wallet', $this->viewBase($request, $user, [
            'title' => 'My Wallet — '.brand()->name(),
            'bodyClass' => 'page-wallet',
            'styles' => ['pages', 'account-hub', 'wallet'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
            'balancePaise' => $wallets->balancePaise($user),
            'transactions' => $ledger['transactions'],
            'hasMoreTransactions' => $ledger['has_more'],
            'filter' => $ledger['filter'],
            'page' => $page,
            'hasAnyTransactions' => $ledger['has_any_transactions'],
            'stats' => $ledger['stats'],
            'cashbackEnabled' => CashbackSettings::enabled(),
            'referralEnabled' => ReferralSettings::enabled(),
            'pendingCashback' => $cashback->pendingCashbackFor($user),
        ]));
    }

    public function refer(Request $request, ReferralService $referrals, CartService $carts): View
    {
        $user = $this->customer($request);
        abort_unless(ReferralSettings::enabled(), 404);

        return view('whatsapp-m.refer', $this->viewBase($request, $user, [
            'title' => 'Refer & Earn — '.brand()->name(),
            'bodyClass' => 'page-refer',
            'styles' => ['pages', 'account-hub', 'referral'],
            'scripts' => ['referral'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
            'summary' => $referrals->summaryFor($user),
            'minFirstOrderPaise' => ReferralSettings::minimumFirstOrderPaise(),
            'maxRewardsPerReferrer' => ReferralSettings::maxRewardsPerReferrer(),
        ]));
    }

    public function subscription(
        Request $request,
        CartService $carts,
        \App\Services\SubscriptionStatusService $statusService,
        \App\Services\SubscriptionStartDateResolver $startDates,
    ): View {
        $user = $this->customer($request);
        $available = \App\Services\SubscriptionSettings::isAvailableForCustomers();
        $nowIst = \Carbon\CarbonImmutable::now('Asia/Kolkata');
        $todayIst = $nowIst->toDateString();

        $mySubscription = \App\Models\Subscription::query()
            ->with(['slot', 'pauses'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending_payment', 'upcoming', 'active', 'paused', 'completed', 'cancelled'])
            ->latest('id')
            ->first();

        abort_if(! $available && $mySubscription === null, 404);

        $deliveredCount = 0;
        $effectiveStatus = null;
        $nextScheduled = null;
        $activePause = null;
        $upcomingPauses = collect();
        $extraDays = 0;

        if ($mySubscription !== null) {
            $deliveredCount = $mySubscription->deliveries()
                ->where('status', \App\Enums\SubscriptionDeliveryStatus::Delivered->value)
                ->count();
            $effectiveStatus = $statusService->effectiveStatus($mySubscription, $nowIst);
            $nextScheduled = $mySubscription->deliveries()
                ->with('slot')
                ->where('status', \App\Enums\SubscriptionDeliveryStatus::Scheduled->value)
                ->where('delivery_date', '>=', $todayIst)
                ->orderBy('delivery_date')
                ->first();

            if ($effectiveStatus === \App\Enums\SubscriptionStatus::Paused) {
                $activePause = $mySubscription->pauses
                    ->filter(fn ($p) => in_array($p->status, [\App\Enums\SubscriptionPauseStatus::Active, \App\Enums\SubscriptionPauseStatus::Scheduled], true)
                        && $p->from_date->toDateString() <= $todayIst
                        && $p->to_date->toDateString() >= $todayIst)
                    ->sortBy('from_date')
                    ->first();
            }

            $upcomingPauses = $mySubscription->pauses
                ->filter(fn ($p) => in_array($p->status, [\App\Enums\SubscriptionPauseStatus::Active, \App\Enums\SubscriptionPauseStatus::Scheduled], true)
                    && $p->to_date->toDateString() >= $todayIst)
                ->sortBy('from_date')
                ->values();

            if ($mySubscription->start_date && $mySubscription->end_date) {
                $span = (int) $mySubscription->start_date->diffInDays($mySubscription->end_date) + 1;
                $extraDays = max(0, $span - (int) $mySubscription->plan_days);
            }
        }

        return view('whatsapp-m.subscription', $this->viewBase($request, $user, [
            'title' => 'Daily Subscription — '.brand()->name(),
            'bodyClass' => 'page-subscription',
            'styles' => ['pages', 'account-hub'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
            'mySubscription' => $mySubscription,
            'deliveredCount' => $deliveredCount,
            'effectiveStatus' => $effectiveStatus,
            'nextScheduledDelivery' => $nextScheduled,
            'activePause' => $activePause,
            'upcomingPauses' => $upcomingPauses,
            'extraDays' => $extraDays,
            'available' => $available,
            'fromPricePaise' => \App\Services\SubscriptionSettings::enabled() ? \App\Services\SubscriptionSettings::fromPricePaise() : null,
            'earliestVacationDate' => $startDates->earliestNoticeDate($nowIst)->toDateString(),
            'noticeCutoffLabel' => \App\Support\Time12h::format(\App\Services\SubscriptionSettings::noticeCutoffTime()),
            'maxPauseDays' => \App\Services\SubscriptionSettings::maxPauseDays(),
            'slotOptions' => \App\Models\SubscriptionSlot::query()->where('is_active', true)->whereNotNull('order_slot')->orderBy('sort_order')->get(),
        ]));
    }

    public function subscriptionAutoRenew(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'auto_renew' => ['required', 'boolean'],
        ]);

        $subscription = \App\Models\Subscription::query()
            ->where('id', (int) $validated['subscription_id'])
            ->where('user_id', $user->id)
            ->first();

        if ($subscription === null) {
            return response()->json(['message' => 'Subscription not found.'], 404);
        }

        $subscription->auto_renew = (bool) $validated['auto_renew'];
        $subscription->save();

        return response()->json(['ok' => true, 'auto_renew' => (bool) $subscription->auto_renew]);
    }

    public function subscriptionAddVacation(Request $request, \App\Services\SubscriptionScheduleService $scheduleService): JsonResponse
    {
        $user = $this->customer($request);
        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $subscription = \App\Models\Subscription::query()
            ->where('id', (int) $validated['subscription_id'])
            ->where('user_id', $user->id)
            ->first();

        if ($subscription === null) {
            return response()->json(['message' => 'Subscription not found.'], 404);
        }

        try {
            $pause = $scheduleService->applyPause(
                subscription: $subscription,
                fromDate: \Carbon\CarbonImmutable::parse($validated['from_date'], 'Asia/Kolkata'),
                toDate: \Carbon\CarbonImmutable::parse($validated['to_date'], 'Asia/Kolkata'),
                requestedBy: 'customer',
                actorUserId: $user->id,
                channel: 'whatsapp',
                note: $validated['note'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? 'Could not schedule vacation.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['ok' => true, 'pause_id' => $pause->id, 'days' => $pause->days]);
    }

    public function subscriptionCancelVacation(Request $request, string $token, int $pauseId, \App\Services\SubscriptionScheduleService $scheduleService): JsonResponse
    {
        $user = $this->customer($request);
        $pause = \App\Models\SubscriptionPause::query()
            ->with('subscription')
            ->where('id', $pauseId)
            ->whereHas('subscription', fn ($q) => $q->where('user_id', $user->id))
            ->first();

        if ($pause === null) {
            return response()->json(['message' => 'Vacation not found.'], 404);
        }

        try {
            $updated = $scheduleService->cancelPause($pause, false, $user->id, 'customer');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? 'Could not cancel vacation.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['ok' => true, 'pause_id' => $updated->id, 'status' => $updated->status->value]);
    }

    public function subscriptionChangeSlot(Request $request, \App\Services\SubscriptionScheduleService $scheduleService): JsonResponse
    {
        $user = $this->customer($request);
        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'slot_id' => ['required', 'integer'],
        ]);

        $subscription = \App\Models\Subscription::query()
            ->with('slot')
            ->where('id', (int) $validated['subscription_id'])
            ->where('user_id', $user->id)
            ->first();

        if ($subscription === null) {
            return response()->json(['message' => 'Subscription not found.'], 404);
        }

        $slot = \App\Models\SubscriptionSlot::query()->find((int) $validated['slot_id']);
        if ($slot === null) {
            return response()->json(['message' => 'Selected delivery slot not found.'], 422);
        }

        try {
            $result = $scheduleService->changeSlot($subscription, $slot, $user, 'customer');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? 'Could not change delivery slot.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'slot_name' => $slot->name,
            'window' => $slot->displayWindow(),
            'effective_date' => $result['effective_date'],
        ]);
    }

    public function orderConfirmation(Request $request, string $token, string $publicReference, CartService $carts): View
    {
        $user = $this->customer($request);
        $resolved = $this->resolveConfirmation($user, $publicReference);
        $attempt = $resolved['attempt'];
        $order = $resolved['order'];

        if ($attempt === null && $order === null) {
            abort(404);
        }

        $state = $this->stateFor($attempt, $order);
        $slotLabel = $order !== null
            ? (DeliverySlot::tryFrom((string) $order->delivery_slot)?->label() ?? (string) $order->delivery_slot)
            : null;
        $cashbackPopupPaise = $state === self::STATE_CONFIRMED && $order !== null && CashbackSettings::enabled()
            ? (int) $order->items->sum('cashback_paise')
            : 0;
        $referralNotice = $state === self::STATE_CONFIRMED && $order !== null
            ? app(ReferralService::class)->confirmationNoticeFor($user)
            : null;

        $styles = $cashbackPopupPaise > 0 ? ['pages', 'account-hub', 'cashback'] : ['pages', 'account-hub'];
        if ($referralNotice !== null) {
            $styles[] = 'referral';
        }

        return view('whatsapp-m.order-confirmation', $this->viewBase($request, $user, [
            'title' => 'Order Confirmation — '.brand()->name(),
            'bodyClass' => 'page-confirm',
            'styles' => $styles,
            'scripts' => $cashbackPopupPaise > 0 ? ['cashback-popup'] : [],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
            'publicReference' => $publicReference,
            'referralNotice' => $referralNotice,
            'state' => $state,
            'attempt' => $attempt,
            'order' => $order,
            'slotLabel' => $slotLabel,
            'address' => $order?->delivery_address_snapshot ?? [],
            'cashbackPopupPaise' => $cashbackPopupPaise,
        ]));
    }

    // -------------------------------------------------------------------------
    // JSON API (Cart)
    // -------------------------------------------------------------------------

    public function cartAdd(Request $request, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $data = Validator::make($request->all(), [
            'product_id' => ['required', 'integer', 'min:1'],
            'product_package_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ])->validate();

        try {
            $carts->add($user, (int) $data['product_id'], (int) $data['product_package_id'], (int) ($data['quantity'] ?? 1));
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to add this item.')], 422);
        }

        return $this->cartPayload($user, $carts, $promotions, 'Added to your basket.');
    }

    public function cartUpdate(Request $request, string $token, int $itemId, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $quantity = (int) $request->input('quantity', 0);

        if ($quantity < 1) {
            $carts->remove($user, $itemId);

            return $this->cartPayload($user, $carts, $promotions, 'Item removed from your basket.');
        }

        try {
            $carts->updateQuantity($user, $itemId, $quantity);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to update quantity.')], 422);
        }

        return $this->cartPayload($user, $carts, $promotions);
    }

    public function cartRemove(Request $request, string $token, int $itemId, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $carts->remove($user, $itemId);

        return $this->cartPayload($user, $carts, $promotions, 'Item removed from your basket.');
    }

    public function basketAdd(Request $request, WeeklyBasketService $weeklyBaskets, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $basketId = (int) $request->input('basket_id', 0);

        try {
            $weeklyBaskets->addToCart($user, $basketId, 1);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to add that basket.')], 422);
        }

        return $this->cartPayload($user, $carts, $promotions, 'Weekly basket added.');
    }

    public function basketUpdate(Request $request, string $token, int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $quantity = (int) $request->input('quantity', 0);

        if ($quantity < 1) {
            $weeklyBaskets->removeCartBasket($user, $lineId);

            return $this->cartPayload($user, $carts, $promotions, 'Weekly basket removed.');
        }

        try {
            $weeklyBaskets->updateCartBasketQuantity($user, $lineId, $quantity);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to update basket quantity.')], 422);
        }

        return $this->cartPayload($user, $carts, $promotions);
    }

    public function basketRemove(Request $request, string $token, int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $weeklyBaskets->removeCartBasket($user, $lineId);

        return $this->cartPayload($user, $carts, $promotions, 'Weekly basket removed.');
    }

    public function giftClaim(Request $request, CartGiftService $gifts, CartService $carts, StorefrontCartPromotionService $promotions): JsonResponse
    {
        $user = $this->customer($request);
        $ruleId = (int) $request->input('rule_id', 0);

        try {
            $gifts->claim($user, $ruleId);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to claim free gift.')], 422);
        }

        return $this->cartPayload($user, $carts, $promotions, 'Gift added to your basket — FREE (₹0).');
    }

    // -------------------------------------------------------------------------
    // JSON API (Serviceability & Addresses)
    // -------------------------------------------------------------------------

    public function areas(Request $request): JsonResponse
    {
        $cityId = (int) $request->query('city_id', 0);
        if ($cityId < 1) {
            return response()->json(['ok' => true, 'areas' => []]);
        }

        $areas = ServiceabilityQuery::serviceableAreasForCity($cityId)
            ->get(['id', 'name'])
            ->map(static fn ($a): array => ['id' => $a->id, 'name' => $a->name])
            ->values();

        return response()->json(['ok' => true, 'areas' => $areas]);
    }

    public function pincodes(Request $request): JsonResponse
    {
        $areaId = (int) $request->query('area_id', 0);
        if ($areaId < 1) {
            return response()->json(['ok' => true, 'pincodes' => []]);
        }

        $pincodes = ServiceabilityQuery::serviceableServiceAreas($areaId)
            ->get(['id', 'pincode', 'area_id'])
            ->map(static fn ($sa): array => ['id' => $sa->id, 'pincode' => $sa->pincode, 'label' => $sa->pincode])
            ->values();

        return response()->json(['ok' => true, 'pincodes' => $pincodes]);
    }

    public function addressStore(Request $request, CustomerPortalService $portal): JsonResponse
    {
        return $this->saveAddress($request, $portal, null);
    }

    public function addressUpdate(Request $request, string $token, int $addressId, CustomerPortalService $portal): JsonResponse
    {
        return $this->saveAddress($request, $portal, $addressId);
    }

    public function addressSetDefault(Request $request, string $token, int $addressId, CustomerPortalService $portal): JsonResponse
    {
        $user = $this->customer($request);
        $address = $this->activeCustomerAddresses($user)->firstWhere('id', $addressId);
        if ($address === null) {
            return response()->json(['ok' => false, 'message' => 'Address not found.'], 404);
        }

        try {
            $portal->setDefaultOwnAddress($user, $address);
        } catch (AuthorizationException) {
            return response()->json(['ok' => false, 'message' => 'You are not allowed to change this address.'], 403);
        }

        return response()->json([
            'ok' => true,
            'address_id' => $address->id,
            'message' => $address->displayLabel().' address is now your default.',
        ]);
    }

    public function addressDelete(Request $request, string $token, int $addressId, CustomerPortalService $portal): JsonResponse
    {
        $user = $this->customer($request);
        $address = $this->activeCustomerAddresses($user)->firstWhere('id', $addressId);
        if ($address === null) {
            return response()->json(['ok' => false, 'message' => 'Address not found.'], 404);
        }

        try {
            $portal->deleteOwnAddress($user, $address);
        } catch (AuthorizationException) {
            return response()->json(['ok' => false, 'message' => 'You are not allowed to delete this address.'], 403);
        }

        return response()->json(['ok' => true, 'message' => 'Address removed.']);
    }

    // -------------------------------------------------------------------------
    // JSON API (Checkout & Payment)
    // -------------------------------------------------------------------------

    public function checkoutSummary(
        Request $request,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        WalletCheckoutPolicy $walletPolicy,
    ): JsonResponse {
        $user = $this->customer($request);
        $addresses = $this->activeCustomerAddresses($user);
        $selectedAddress = $this->resolveSelectedAddress($user, $this->inputAddressId($request), $addresses);
        $couponCode = trim((string) $request->input('coupon_code', ''));
        $useWallet = filter_var($request->input('use_wallet', false), FILTER_VALIDATE_BOOLEAN);

        $totals = $this->computeTotals($user, $carts, $promotions, $selectedAddress, $couponCode);
        $selectedServiceable = $selectedAddress !== null
            && $selectedAddress->isServiceable()
            && ($totals['delivery']['is_configured'] ?? false)
            && $totals['delivery']['amount_paise'] !== null;
        $walletSummary = $walletPolicy->summaryFor($user, $useWallet && $totals['has_lines'] && $selectedServiceable, (int) $totals['grand_total_paise']);
        $payablePaise = max(0, (int) $totals['grand_total_paise'] - (int) $walletSummary['applied_paise']);

        return response()->json([
            'ok' => true,
            'address_id' => $selectedAddress?->id,
            'address_serviceable' => $selectedServiceable,
            'address_pill' => $selectedAddress !== null
                ? collect([trim((string) ($selectedAddress->area ?: $selectedAddress->city)), trim((string) $selectedAddress->pincode)])->filter()->implode(' · ')
                : 'Add address',
            'subtotal_paise' => (int) $totals['merchandise_subtotal_paise'],
            'subtotal_formatted' => self::formatPaise((int) $totals['merchandise_subtotal_paise']),
            'deal_discount_paise' => (int) $totals['deal_discount_paise'],
            'deal_discount_formatted' => self::formatPaise((int) $totals['deal_discount_paise']),
            'coupon_code' => (string) $totals['applied_coupon_code'],
            'coupon_discount_paise' => (int) $totals['coupon_discount_paise'],
            'coupon_discount_formatted' => self::formatPaise((int) $totals['coupon_discount_paise']),
            'coupon_removed_message' => (string) $totals['coupon_removed_message'],
            'delivery_paise' => (int) $totals['delivery_paise'],
            'delivery_label' => (int) $totals['delivery_paise'] > 0 ? self::formatPaise((int) $totals['delivery_paise']) : ((string) ($totals['delivery']['label'] ?? 'Free')),
            'wallet_balance_paise' => (int) $walletSummary['balance_paise'],
            'wallet_balance_formatted' => self::formatPaise((int) $walletSummary['balance_paise']),
            'wallet_usable_paise' => (int) $walletSummary['usable_paise'],
            'wallet_applied_paise' => (int) $walletSummary['applied_paise'],
            'wallet_applied_formatted' => self::formatPaise((int) $walletSummary['applied_paise']),
            'wallet_state' => (string) $walletSummary['state'],
            'wallet_hint' => match ((string) $walletSummary['state']) {
                WalletCheckoutPolicy::STATE_EMPTY => 'Cashback you earn can be used here',
                WalletCheckoutPolicy::STATE_TOO_SMALL => "Wallet can't be used on an order this small",
                WalletCheckoutPolicy::STATE_CAPPED => 'You can use up to '.self::formatPaise((int) $walletSummary['usable_paise']).' on this order (at least '.self::formatPaise((int) $walletSummary['minimum_order_paise']).' must be paid online)',
                default => '',
            },
            'wallet_cap_label' => (int) $walletSummary['usable_paise'] < (int) $walletSummary['balance_paise']
                ? 'max '.self::formatPaise((int) $walletSummary['usable_paise']).' on this order'
                : '',
            'grand_total_paise' => (int) $totals['grand_total_paise'],
            'payable_paise' => $payablePaise,
            'payable_formatted' => self::formatPaise($payablePaise),
            'below_minimum' => (bool) $totals['below_minimum'],
            'pay_enabled' => $selectedServiceable && ! $totals['below_minimum'] && (bool) $totals['has_lines'],
        ]);
    }

    public function walletFragment(Request $request, WalletService $wallets): JsonResponse
    {
        $user = $this->customer($request);
        $filter = $this->normalizeWalletFilter((string) $request->query('filter', 'all'));
        $page = max(1, min(50, (int) $request->query('page', 1)));
        $ledger = $wallets->customerLedgerViewData($user, $filter, self::WALLET_PER_PAGE * $page);

        $token = $this->token($request);
        $html = view('components.wallet-history-list', [
            'transactions' => $ledger['transactions'],
            'hasMoreTransactions' => $ledger['has_more'],
            'hasAnyTransactions' => $ledger['has_any_transactions'],
            'filter' => $ledger['filter'],
            'page' => $page,
            'cashbackEnabled' => CashbackSettings::enabled(),
            'emptyListText' => 'cashback, referral rewards and refunds',
            'shopUrl' => mUrl('', $token),
            'orderRouteName' => null,
            'statelessUrl' => mUrl('wallet', $token),
        ])->render();

        return response()->json([
            'ok' => true,
            'filter' => $ledger['filter'],
            'page' => $page,
            'has_more' => $ledger['has_more'],
            'html' => $html,
        ]);
    }

    public function checkoutCoupon(
        Request $request,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
    ): JsonResponse {
        $user = $this->customer($request);

        try {
            $promotions->assertStorefrontCouponsEnabled();
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Coupons are currently unavailable.')], 422);
        }

        $nextCode = $promotions->normalizeEnteredCode((string) $request->input('code', ''));
        if ($nextCode === null) {
            return response()->json(['ok' => false, 'message' => 'Enter a coupon code to apply.'], 422);
        }

        $check = $promotions->validateCouponForUser($user, $nextCode);
        if (! $check['ok']) {
            return response()->json(['ok' => false, 'message' => (string) $check['message']], 422);
        }

        $priced = $promotions->priceForUser($user, $nextCode);
        $winner = $priced['coupon'];
        if ($winner === null || (int) $priced['coupon_discount_paise'] <= 0) {
            return response()->json(['ok' => false, 'message' => $promotions->rejectionMessageForUser($user, $nextCode)], 422);
        }

        $totals = $this->computeTotals($user, $carts, $promotions, $this->resolveSelectedAddress($user, $this->inputAddressId($request)), $winner->code);

        return response()->json([
            'ok' => true,
            'code' => (string) $winner->code,
            'message' => (string) ($priced['application_message'] ?? ('Coupon '.$winner->code.' applied.')),
            'totals' => [
                'coupon_discount_paise' => $totals['coupon_discount_paise'],
                'grand_total_paise' => $totals['grand_total_paise'],
                'grand_total_formatted' => self::formatPaise($totals['grand_total_paise']),
            ],
        ]);
    }

    public function checkoutPay(
        Request $request,
        WebviewCheckoutPaymentService $payments,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
    ): JsonResponse {
        $user = $this->customer($request);
        $addressId = $this->inputAddressId($request);
        $address = $this->resolveSelectedAddress($user, $addressId);

        if ($address === null) {
            return response()->json(['ok' => false, 'message' => 'Add a delivery address to continue.'], 422);
        }

        if (! $address->isServiceable()) {
            return response()->json(['ok' => false, 'message' => 'This address is not currently serviceable.'], 422);
        }

        $allowedDates = array_column($this->upcomingDeliveryDates(), 'iso');
        $date = (string) $request->input('scheduled_delivery_date', '');
        if (! in_array($date, $allowedDates, true)) {
            return response()->json(['ok' => false, 'message' => 'Select an upcoming delivery date.'], 422);
        }

        $slot = (string) $request->input('delivery_slot', '');
        if (! in_array($slot, array_column(DeliverySlot::checkoutOptions(), 'value'), true)) {
            return response()->json(['ok' => false, 'message' => 'Choose a delivery slot.'], 422);
        }

        $couponCode = trim((string) $request->input('coupon_code', ''));
        $totals = $this->computeTotals($user, $carts, $promotions, $address, $couponCode);

        if ($totals['coupon_removed_message'] !== '') {
            return response()->json([
                'ok' => false,
                'coupon_removed' => true,
                'message' => $totals['coupon_removed_message'].' It was removed — please review your total.',
            ], 422);
        }

        try {
            $started = $payments->start($user, [
                'customer_address_id' => $address->id,
                'scheduled_delivery_date' => $date,
                'delivery_slot' => $slot,
                'delivery_instructions' => mb_substr((string) $request->input('delivery_instructions', ''), 0, 500),
                'coupon_code' => $totals['applied_coupon_code'] !== '' ? $totals['applied_coupon_code'] : null,
                'use_wallet' => filter_var($request->input('use_wallet', false), FILTER_VALIDATE_BOOLEAN),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to start payment.')], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => 'Unable to start the payment. Please try again.'], 500);
        }

        $attempt = $started['attempt'];

        if ((int) $attempt->amount_paise === 0) {
            $result = $payments->completeWithWallet($user, $attempt);
            if ($result['status'] === WebviewCheckoutPaymentService::STATUS_CONFIRMED && $result['attempt'] !== null) {
                return response()->json([
                    'ok' => true,
                    'wallet_only' => true,
                    'redirect_url' => mUrl('order-confirmation/'.$result['attempt']->public_reference, $this->token($request)),
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => (string) ($result['attempt']?->failure_message ?: 'Wallet balance changed, please retry.'),
            ], 422);
        }

        $normalizer = app(MobileNumberNormalizer::class);
        $contact = $normalizer->canonical($user->mobile_number)
            ?? $normalizer->canonical((string) $address->recipient_mobile)
            ?? '';

        return response()->json([
            'ok' => true,
            'wallet_only' => false,
            'razorpay' => [
                'keyId' => $started['key_id'],
                'orderId' => (string) $attempt->razorpay_order_id,
                'amount' => (int) $attempt->amount_paise,
                'currency' => 'INR',
                'reference' => $attempt->public_reference,
                'brand' => brand()->name(),
                'name' => (string) $address->recipient_name,
                'contact' => $contact,
                'email' => (string) ($user->email ?? ''),
            ],
        ]);
    }

    public function checkoutConfirm(Request $request, WebviewCheckoutPaymentService $payments): JsonResponse
    {
        $user = $this->customer($request);
        $data = Validator::make($request->all(), [
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ])->validate();

        $result = $payments->confirmCallback(
            $user,
            (string) $data['razorpay_order_id'],
            (string) $data['razorpay_payment_id'],
            (string) $data['razorpay_signature'],
        );

        if ($result['status'] === WebviewCheckoutPaymentService::STATUS_REJECTED || $result['attempt'] === null) {
            return response()->json([
                'ok' => false,
                'message' => 'We could not verify that payment. If money was deducted it will be refunded automatically. Your basket is unchanged.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'status' => $result['status'],
            'redirect_url' => mUrl('order-confirmation/'.$result['attempt']->public_reference, $this->token($request)),
        ]);
    }

    public function walletData(Request $request, WalletService $wallets): JsonResponse
    {
        $user = $this->customer($request);
        $filter = $this->normalizeWalletFilter((string) $request->query('filter', 'all'));
        $page = max(1, min(50, (int) $request->query('page', 1)));
        $ledger = $wallets->customerLedgerViewData($user, $filter, self::WALLET_PER_PAGE * $page);

        return response()->json([
            'ok' => true,
            'filter' => $ledger['filter'],
            'page' => $page,
            'balance_paise' => $wallets->balancePaise($user),
            'has_more' => $ledger['has_more'],
            'transactions' => $ledger['transactions'],
        ]);
    }

    public function orderConfirmationStatus(Request $request, string $token, string $publicReference): JsonResponse
    {
        $user = $this->customer($request);
        $resolved = $this->resolveConfirmation($user, $publicReference);

        if ($resolved['attempt'] === null && $resolved['order'] === null) {
            return response()->json(['ok' => false, 'message' => 'Order not found.'], 404);
        }

        return response()->json([
            'ok' => true,
            'state' => $this->stateFor($resolved['attempt'], $resolved['order']),
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function saveAddress(Request $request, CustomerPortalService $portal, ?int $editingId): JsonResponse
    {
        $user = $this->customer($request);
        $rawMobile = substr(preg_replace('/\D+/', '', (string) $request->input('recipient_mobile', '')) ?? '', -10);

        $input = $request->all();
        $input['recipient_mobile'] = $rawMobile;

        $validator = Validator::make($input, array_merge([
            'address_type' => ['required', Rule::in(AddressType::values())],
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_mobile' => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'service_area_id' => ['required', 'integer', 'exists:service_areas,id'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'is_default' => ['boolean'],
            'save_customer_name' => ['boolean'],
        ], \App\Support\AddressPin::rules(landmarkRequired: $editingId === null)), \App\Support\AddressPin::messages());

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $owned = $this->activeCustomerAddresses($user);
        $existing = $editingId !== null ? $owned->firstWhere('id', $editingId) : null;

        if ($editingId !== null && $existing === null) {
            return response()->json(['ok' => false, 'message' => 'Address not found.'], 404);
        }

        try {
            $pin = \App\Support\AddressPin::normalize([
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'location_source' => $request->input('location_source'),
            ], $existing);
        } catch (ValidationException $e) {
            return response()->json([
                'ok' => false,
                'message' => $this->firstError($e, 'Please select a valid pin location.'),
                'errors' => $e->errors(),
            ], 422);
        }

        $forceDefault = $existing !== null ? $existing->is_default : $owned->isEmpty();
        $cleanName = trim((string) $validated['recipient_name']);

        $payload = [
            'address_type' => $validated['address_type'],
            'recipient_name' => $cleanName,
            'recipient_mobile' => '+91'.$rawMobile,
            'address_line_1' => trim((string) $validated['address_line_1']),
            'address_line_2' => trim((string) ($validated['address_line_2'] ?? '')) ?: null,
            'landmark' => trim((string) ($validated['landmark'] ?? '')) ?: null,
            'latitude' => $pin['latitude'],
            'longitude' => $pin['longitude'],
            'location_source' => $pin['location_source'],
            'location_set_at' => $pin['location_set_at'],
            'city_id' => $validated['city_id'],
            'area_id' => $validated['area_id'],
            'service_area_id' => $validated['service_area_id'],
            'service_area_match_type' => ServiceAreaMatchType::Exact->value,
            'delivery_instructions' => trim((string) ($validated['delivery_instructions'] ?? '')) ?: null,
            'is_default' => $forceDefault || (bool) ($validated['is_default'] ?? false),
            'is_active' => true,
        ];

        try {
            $saved = $existing !== null
                ? $portal->updateOwnAddress($user, $existing, $payload)
                : $portal->addOwnAddress($user, $payload);

            if (! empty($validated['save_customer_name']) && $cleanName !== '' && $cleanName !== $user->name) {
                $portal->updateOwnProfile($user, ['name' => $cleanName]);
            }
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $this->firstError($e, 'Unable to save address.'), 'errors' => $e->errors()], 422);
        } catch (AuthorizationException) {
            return response()->json(['ok' => false, 'message' => 'You are not allowed to change this address.'], 403);
        }

        $fromCheckout = filter_var($request->input('from_checkout', false), FILTER_VALIDATE_BOOLEAN);
        $token = $this->token($request);

        return response()->json([
            'ok' => true,
            'address_id' => $saved->id,
            'message' => $existing !== null ? 'Address updated.' : 'Address saved.',
            'redirect_url' => $fromCheckout
                ? mUrl('checkout', $token, ['address_id' => $saved->id])
                : mUrl('address', $token),
        ]);
    }

    private function cartPayload(User $user, CartService $carts, StorefrontCartPromotionService $promotions, ?string $message = null): JsonResponse
    {
        $totals = $this->computeTotals($user, $carts, $promotions, $this->resolveSelectedAddress($user));
        $summary = $totals['summary'];
        $hasLines = (bool) $totals['has_lines'];
        $belowMin = (bool) $totals['below_minimum'];
        $qty = (int) $totals['total_quantity'];
        $minFormatted = self::formatPaise((int) $totals['minimum_order_value_paise']);
        $remFormatted = self::formatPaise((int) $totals['remaining_to_minimum_paise']);
        $hasUnavailable = (bool) ($summary['has_unavailable'] ?? false);

        if (! $hasLines) {
            $hint = 'Minimum order '.$minFormatted;
        } elseif ($belowMin) {
            $hint = 'Add '.$remFormatted.' more (min '.$minFormatted.')';
        } else {
            $hint = $qty.' '.($qty === 1 ? 'item' : 'items').' in basket';
        }

        return response()->json([
            'ok' => true,
            'message' => $message,
            'cart_count' => $qty,
            'has_lines' => $hasLines,
            'merchandise_subtotal_paise' => (int) $totals['merchandise_subtotal_paise'],
            'merchandise_subtotal_formatted' => self::formatPaise((int) $totals['merchandise_subtotal_paise']),
            'deal_discount_paise' => (int) $totals['deal_discount_paise'],
            'deal_discount_formatted' => self::formatPaise((int) $totals['deal_discount_paise']),
            'coupon_discount_paise' => (int) $totals['coupon_discount_paise'],
            'coupon_discount_formatted' => self::formatPaise((int) $totals['coupon_discount_paise']),
            'applied_coupon_code' => (string) $totals['applied_coupon_code'],
            'delivery_paise' => (int) $totals['delivery_paise'],
            'delivery_label' => (string) ($totals['delivery']['label'] ?? 'Calculated at checkout'),
            'merchandise_net_paise' => (int) $totals['merchandise_net_paise'],
            'grand_total_paise' => (int) $totals['grand_total_paise'],
            'grand_total_formatted' => self::formatPaise((int) $totals['grand_total_paise']),
            'minimum_order_value_paise' => (int) $totals['minimum_order_value_paise'],
            'minimum_order_value_formatted' => $minFormatted,
            'below_minimum' => $belowMin,
            'remaining_to_minimum_paise' => (int) $totals['remaining_to_minimum_paise'],
            'remaining_to_minimum_formatted' => $remFormatted,
            'hint' => $hint,
            'checkout_enabled' => $hasLines && ! $belowMin && ! $hasUnavailable,
            'lines' => array_map(static fn (array $l): array => [
                'id' => (int) ($l['id'] ?? 0),
                'product_id' => (int) ($l['product_id'] ?? 0),
                'product_package_id' => (int) ($l['product_package_id'] ?? 0),
                'name' => (string) ($l['name'] ?? ''),
                'package_label' => (string) ($l['package_label'] ?? ''),
                'quantity' => (int) ($l['quantity'] ?? 0),
                'unit_price_paise' => (int) ($l['unit_price_paise'] ?? 0),
                'line_total_paise' => (int) ($l['line_total_paise'] ?? 0),
                'line_total_formatted' => self::formatPaise((int) ($l['line_total_paise'] ?? 0)),
            ], $summary['lines'] ?? []),
            'basket_lines' => array_map(static fn (array $b): array => [
                'id' => (int) ($b['id'] ?? 0),
                'weekly_basket_id' => (int) ($b['weekly_basket_id'] ?? 0),
                'name' => (string) ($b['name'] ?? 'Weekly Basket'),
                'quantity' => (int) ($b['quantity'] ?? 0),
                'unit_price_paise' => (int) ($b['unit_price_paise'] ?? 0),
                'line_total_paise' => (int) ($b['line_total_paise'] ?? 0),
                'line_total_formatted' => self::formatPaise((int) ($b['line_total_paise'] ?? 0)),
            ], $summary['basket_lines'] ?? []),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function viewBase(Request $request, User $user, array $data): array
    {
        $token = $this->token($request);
        $selectedAddress = $this->resolveSelectedAddress($user, $this->queryAddressId($request));
        $addressLabel = $selectedAddress !== null
            ? collect([trim((string) ($selectedAddress->area ?: $selectedAddress->city)), trim((string) $selectedAddress->pincode)])->filter()->implode(' · ')
            : null;

        return array_merge($data, [
            'mToken' => $token,
            'mAddressLabel' => $addressLabel,
            'mBaseUrl' => mUrl('', $token),
        ]);
    }

    private function customer(Request $request): User
    {
        $user = $request->attributes->get('whatsapp_customer');
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function token(Request $request): string
    {
        return (string) $request->attributes->get('whatsapp_link_token', $request->route('token', ''));
    }

    private function queryAddressId(Request $request): ?int
    {
        $id = (int) $request->query('address_id', 0);

        return $id > 0 ? $id : null;
    }

    private function inputAddressId(Request $request): ?int
    {
        $id = (int) $request->input('customer_address_id', 0);

        return $id > 0 ? $id : null;
    }

    /**
     * @return Collection<int, CustomerAddress>
     */
    private function activeCustomerAddresses(User $user): Collection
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
     * @param  Collection<int, CustomerAddress>|null  $addresses
     */
    private function resolveSelectedAddress(User $user, ?int $preferredId = null, ?Collection $addresses = null): ?CustomerAddress
    {
        $addresses ??= $this->activeCustomerAddresses($user);
        if ($addresses->isEmpty()) {
            return null;
        }

        if ($preferredId !== null && $preferredId > 0) {
            $wanted = $addresses->firstWhere('id', $preferredId);
            if ($wanted !== null) {
                return $wanted;
            }
        }

        return $addresses->firstWhere('is_default', true) ?? $addresses->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function computeTotals(
        User $user,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        ?CustomerAddress $selectedAddress = null,
        string $couponCode = '',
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
            ? $promotions->normalizeEnteredCode($couponCode)
            : null;
        $couponRemovedMessage = '';

        if ($storedCoupon !== null) {
            $check = $promotions->validateCouponForUser($user, $storedCoupon);
            if (! $check['ok']) {
                $couponRemovedMessage = (string) $check['message'];
                $storedCoupon = null;
            }
        }

        $promo = $promotions->priceForUser($user, $storedCoupon);
        $appliedCouponCode = '';
        if ($storedCoupon !== null) {
            if (($promo['coupon'] ?? null) !== null && (int) ($promo['coupon_discount_paise'] ?? 0) > 0) {
                $appliedCouponCode = (string) $promo['coupon']->code;
            } else {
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

    /**
     * @param  list<array<string, mixed>>  $payloads
     * @return list<array<string, mixed>>
     */
    private function presentBasketCards(array $payloads, WeeklyBasketService $weeklyBaskets, CartService $carts, User $user, string $search): array
    {
        if ($payloads === []) {
            return [];
        }

        $term = mb_strtolower($search);
        if ($term !== '') {
            $payloads = array_values(array_filter($payloads, static function (array $basket) use ($term): bool {
                if (str_contains(mb_strtolower((string) $basket['name']), $term)) {
                    return true;
                }
                foreach ($basket['components'] ?? [] as $component) {
                    if (str_contains(mb_strtolower((string) ($component['name'] ?? '')), $term)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        if ($payloads === []) {
            return [];
        }

        $cartLines = collect($weeklyBaskets->presentCartLinesForUser($user))->keyBy('weekly_basket_id');
        $productIds = collect($payloads)
            ->flatMap(static fn (array $b): array => array_column($b['components'] ?? [], 'product_id'))
            ->map(static fn ($id): int => (int) $id)
            ->unique()->values()->all();
        $products = Product::query()->with(['packages', 'storeInventories', 'category'])->whereIn('id', $productIds)->get()->keyBy('id');

        return array_map(function (array $basket) use ($cartLines, $products, $carts): array {
            $maxUnits = PHP_INT_MAX;
            foreach ($basket['components'] ?? [] as $component) {
                $product = $products->get((int) $component['product_id']);
                $package = $product?->packages->firstWhere('id', (int) $component['product_package_id']);
                $componentQty = max(1, (int) ($component['quantity'] ?? 1));
                $maxUnits = min($maxUnits, intdiv($carts->maxPurchasableUnitsFor($product, $package), $componentQty));
            }
            $maxUnits = $maxUnits === PHP_INT_MAX ? 0 : $maxUnits;
            $line = $cartLines->get((int) $basket['id']);
            $endsAt = $basket['ends_at'] !== null ? Carbon::parse($basket['ends_at'])->timezone('Asia/Kolkata') : null;

            $basket['cart_line_id'] = $line['id'] ?? null;
            $basket['qty'] = (int) ($line['quantity'] ?? 0);
            $basket['max_units'] = $maxUnits;
            $basket['in_stock'] = $maxUnits >= 1;
            $basket['price_formatted'] = self::formatPaise((int) $basket['selling_price_paise']);
            $basket['mrp_formatted'] = (int) $basket['mrp_paise'] > (int) $basket['selling_price_paise'] ? self::formatPaise((int) $basket['mrp_paise']) : null;
            $basket['savings_formatted'] = (int) $basket['savings_paise'] > 0 ? self::formatPaise((int) $basket['savings_paise']) : null;
            $basket['valid_until_label'] = $endsAt?->format('j M');
            $basket['includes_label'] = collect($basket['components'] ?? [])
                ->map(static fn (array $c): string => ((int) $c['quantity'] > 1 ? (int) $c['quantity'].'× ' : '').$c['name'].' '.$c['package_label'])
                ->implode(', ');

            return $basket;
        }, $payloads);
    }

    /**
     * @return array{attempt: ?CheckoutPaymentAttempt, order: ?Order}
     */
    private function resolveConfirmation(User $user, string $publicReference): array
    {
        $profileId = (int) $user->customerProfile?->id;
        $attempt = app(WebviewCheckoutPaymentService::class)->attemptFor($user, $publicReference);
        $order = $attempt?->order_id !== null
            ? Order::query()->with(['items', 'refunds'])->whereKey($attempt->order_id)->where('customer_profile_id', $profileId)->first()
            : null;

        if ($attempt === null) {
            $order = Order::query()
                ->with(['items', 'refunds'])
                ->where('order_code', $publicReference)
                ->where('customer_profile_id', $profileId)
                ->first();
        }

        return ['attempt' => $attempt, 'order' => $order];
    }

    private function stateFor(?CheckoutPaymentAttempt $attempt, ?Order $order): string
    {
        if ($order !== null) {
            $refundQueued = $order->refunds->contains(
                static fn ($refund): bool => in_array($refund->trigger_type, ['reservation_failure', 'payment_mismatch'], true),
            );

            return $refundQueued || $order->order_status === OrderStatus::Cancelled
                ? self::STATE_REFUNDING
                : self::STATE_CONFIRMED;
        }

        if ($attempt === null) {
            return self::STATE_FAILED;
        }

        if (in_array($attempt->failure_code, CheckoutPaymentAttemptService::UNFULFILLED_FAILURE_CODES, true)) {
            return self::STATE_REFUNDING;
        }

        if ($attempt->status === CheckoutPaymentAttemptStatus::Failed) {
            return self::STATE_FAILED;
        }

        $stale = $attempt->razorpay_payment_id === null
            && $attempt->created_at !== null
            && $attempt->created_at->lt(now()->subMinutes(self::PENDING_WINDOW_MINUTES));

        if ($attempt->status === CheckoutPaymentAttemptStatus::Superseded || $stale) {
            return self::STATE_NOT_COMPLETED;
        }

        return self::STATE_PENDING;
    }

    private function hasOnlyWhatsappProfileName(User $user): bool
    {
        return $user->customerProfile?->registration_source === RegistrationSource::Whatsapp
            || $user->name === 'WhatsApp Customer';
    }

    private function normalizeWalletFilter(string $filter): string
    {
        return in_array($filter, ['all', 'earned', 'spent', 'refunds'], true) ? $filter : 'all';
    }

    /**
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

    private function firstError(ValidationException $exception, string $fallback): string
    {
        return (string) (collect($exception->errors())->flatten()->first() ?: $fallback);
    }

    public static function formatPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $abs = abs($paise);

        return $abs % 100 === 0
            ? $sign.'₹'.number_format(intdiv($abs, 100), 0)
            : $sign.'₹'.number_format($abs / 100, 2);
    }
}
