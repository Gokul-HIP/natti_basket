<?php

namespace App\Services;

use App\Enums\CartItemAvailability;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\DealCampaignProduct;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Support\QuantityScale;
use App\Support\ServiceabilityQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly StorefrontCatalogueService $catalogue,
        private readonly DealCampaignService $deals,
    ) {}

    public function getOrCreateCart(User $user): Cart
    {
        return Cart::query()->firstOrCreate(['user_id' => $user->id]);
    }

    /**
     * @return Collection<int, CartItem>
     */
    public function itemsForUser(User $user): Collection
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return new Collection;
        }

        return $this->loadItemsQuery($cart->id)->get();
    }

    public function totalQuantityForUser(User $user): int
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return 0;
        }

        $productQty = (int) CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->sum('quantity');

        $basketQty = (int) CartWeeklyBasketLine::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->sum('quantity');

        return $productQty + $basketQty;
    }

    public function distinctProductCountForUser(User $user): int
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return 0;
        }

        return (int) CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->distinct('product_id')
            ->count('product_id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function presentLinesForUser(User $user, ?ServiceArea $serviceArea = null): array
    {
        return $this->presentLinesWithStock($user, $serviceArea)['lines'];
    }

    /**
     * @return array{lines: list<array<string, mixed>>, shortfalls: list<string>}
     */
    private function presentLinesWithStock(User $user, ?ServiceArea $serviceArea): array
    {
        $items = $this->itemsForUser($user);
        $liveDeals = $this->deals->liveDealsForProducts(
            $items->pluck('product')->filter()->values(),
        );

        $check = app(CartAvailabilityService::class)->checkForUser($user, $serviceArea);

        return [
            'lines' => $items
                ->map(fn (CartItem $item): array => $this->applyStockAvailability(
                    $this->presentLine($item, $liveDeals),
                    $check['lines'][(int) $item->id] ?? null,
                ))
                ->values()
                ->all(),
            'shortfalls' => $check['shortfalls'],
        ];
    }

    /**
     * Overlay the shared cart stock rule (CartAvailabilityService) on a presented line.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>|null  $stock
     * @return array<string, mixed>
     */
    private function applyStockAvailability(array $line, ?array $stock): array
    {
        if ($stock === null) {
            return $line + ['stock_status' => null, 'stock_label' => null];
        }

        $line['stock_status'] = $stock['status'];
        $line['stock_label'] = $stock['message'];
        $line['stock_available_units'] = $stock['available_units'];
        $line['stock_available_display'] = $stock['available_display'];

        if (($line['availability'] ?? null) !== CartItemAvailability::Available) {
            return $line;
        }

        $line['max_quantity'] = $stock['max_units'];
        $line['can_increase'] = (bool) $stock['can_increase'];

        if ($stock['status'] !== CartAvailabilityService::STATUS_OK) {
            $line['is_purchasable'] = false;
            $line['availability_message'] = $stock['message'];
            $line['availability_explanation'] = $stock['message'];
        } elseif (! $stock['can_increase']) {
            $line['availability_message'] = $stock['message'];
        } else {
            $line['availability_message'] = null;
        }

        return $line;
    }

    /**
     * Charged unit price for a cart line: the live Deal of the Day price when one applies to the
     * package (same rule as the catalogue and checkout), otherwise the package selling price.
     *
     * @param  array<int, DealCampaignProduct>|null  $liveDeals  keyed by product id; null resolves for this line only
     * @return array{regular_unit_paise: int, unit_paise: int, deal_row: ?DealCampaignProduct}|null
     */
    public function resolveLineUnitPricing(?Product $product, ?ProductPackage $package, ?array $liveDeals = null): ?array
    {
        if ($product === null || $package === null) {
            return null;
        }

        $liveDeals ??= $this->deals->liveDealsForProducts([$product]);
        $dealRow = $liveDeals[(int) $product->id] ?? null;
        $deal = $this->deals->packageDealPrice($product, $package, $dealRow);
        $regular = (int) $package->selling_price_paise;

        return [
            'regular_unit_paise' => $regular,
            'unit_paise' => $deal['deal_unit_paise'] ?? $regular,
            'deal_row' => $deal !== null ? $dealRow : null,
        ];
    }

    /**
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     distinct_count: int,
     *     total_quantity: int,
     *     purchasable_subtotal_paise: int,
     *     unavailable_count: int,
     *     has_unavailable: bool,
     *     minimum_order_value_paise: int,
     *     below_minimum: bool,
     *     remaining_to_minimum_paise: int,
     *     delivery_charge_paise: ?int,
     *     delivery_is_free: bool,
     *     delivery_is_configured: bool,
     *     delivery_label: string,
     *     total_payable_paise: int
     * }
     */
    public function summarizeForUser(User $user, ?ServiceArea $serviceArea = null): array
    {
        $presented = $this->presentLinesWithStock($user, $serviceArea);
        $lines = $presented['lines'];
        $basketLines = app(WeeklyBasketService::class)->presentCartLinesForUser($user);
        $summary = $this->summarizeLines($lines, $this->deliveryChargeForUser($user));

        $stockMessages = [];
        foreach ($lines as $line) {
            if (in_array($line['stock_status'] ?? null, [CartAvailabilityService::STATUS_LIMITED, CartAvailabilityService::STATUS_OUT_OF_STOCK], true)) {
                $stockMessages[] = $line['name'].' ('.$line['package_label'].'): '.$line['stock_label'];
            }
        }
        $stockMessages = array_merge($stockMessages, $presented['shortfalls']);

        $summary['stock_messages'] = $stockMessages;
        $summary['has_stock_issue'] = $stockMessages !== [];
        if ($presented['shortfalls'] !== []) {
            $summary['has_unavailable'] = true;
            $summary['unavailable_count'] = (int) $summary['unavailable_count'] + count($presented['shortfalls']);
        }

        $basketSubtotal = 0;
        $basketQuantity = 0;
        foreach ($basketLines as $basketLine) {
            $basketQuantity += (int) ($basketLine['quantity'] ?? 0);
            if ($basketLine['is_purchasable'] ?? true) {
                $basketSubtotal += (int) ($basketLine['line_total_paise'] ?? 0);
            }
        }

        $purchasableSubtotal = (int) $summary['purchasable_subtotal_paise'] + $basketSubtotal;
        $minimum = (int) $summary['minimum_order_value_paise'];
        $deliveryPaise = ($summary['delivery_is_configured'] && $summary['delivery_charge_paise'] !== null)
            ? max(0, (int) $summary['delivery_charge_paise'])
            : 0;

        $summary['basket_lines'] = $basketLines;
        $summary['total_quantity'] = (int) $summary['total_quantity'] + $basketQuantity;
        $summary['purchasable_subtotal_paise'] = $purchasableSubtotal;
        $summary['below_minimum'] = $purchasableSubtotal < $minimum;
        $summary['remaining_to_minimum_paise'] = max(0, $minimum - $purchasableSubtotal);
        $summary['total_payable_paise'] = $purchasableSubtotal + $deliveryPaise;

        return $summary;
    }

    /**
     * Resolve delivery charge from the customer's default linked service area.
     *
     * @return array{
     *     amount_paise: ?int,
     *     is_free: bool,
     *     is_configured: bool,
     *     source: string,
     *     label: string
     * }
     */
    public function deliveryChargeForUser(User $user): array
    {
        $user->loadMissing(['customerProfile.defaultAddress.serviceArea']);
        $serviceArea = $user->customerProfile?->defaultAddress?->serviceArea;

        if ($serviceArea === null) {
            return [
                'amount_paise' => null,
                'is_free' => false,
                'is_configured' => false,
                'source' => 'No Default Address',
                'label' => 'Add a delivery address',
            ];
        }

        return ServiceabilityQuery::resolveDeliveryCharge($serviceArea);
    }

    /**
     * Admin customer-details cart view (includes unavailable products safely).
     *
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     distinct_count: int,
     *     total_quantity: int,
     *     purchasable_subtotal_paise: int,
     *     unavailable_count: int,
     *     has_unavailable: bool,
     *     minimum_order_value_paise: int,
     *     below_minimum: bool,
     *     remaining_to_minimum_paise: int,
     *     delivery_charge_paise: ?int,
     *     delivery_is_free: bool,
     *     delivery_is_configured: bool,
     *     delivery_label: string,
     *     total_payable_paise: int
     * }
     */
    public function summarizeForAdmin(User $user): array
    {
        return $this->summarizeForUser($user);
    }

    public function add(User $user, int $productId, int $productPackageId, int $quantity = 1): CartItem
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be at least 1.',
            ]);
        }

        [$product, $package] = $this->assertPurchasableProductPackage($productId, $productPackageId);

        return DB::transaction(function () use ($user, $product, $package, $quantity): CartItem {
            $cart = $this->getOrCreateCart($user);
            $cart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();

            $existing = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('product_id', $product->id)
                ->where('product_package_id', $package->id)
                ->whereNull('committed_order_id')
                ->lockForUpdate()
                ->first();

            $currentQty = $existing?->quantity ?? 0;
            $limit = app(CartAvailabilityService::class)->maxUnitsForLine($user, $product, $package, $existing?->id);
            $maxUnits = $limit['max_units'];
            if ($maxUnits < 1) {
                throw ValidationException::withMessages([
                    'quantity' => $limit['has_stock'] && $limit['available_milli'] > 0
                        ? 'Only '.$limit['display'].' left, which is less than one '.$package->label().' pack.'
                        : 'This product is currently out of stock.',
                ]);
            }

            $requested = $currentQty + $quantity;
            if ($requested > $maxUnits) {
                if ($currentQty >= $maxUnits) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Only '.$limit['display'].' left.',
                    ]);
                }

                $quantity = $maxUnits - $currentQty;
            }

            if ($existing !== null) {
                $existing->quantity = $currentQty + $quantity;
                $existing->save();
                $this->invalidateCheckoutAttempts($user);

                return $existing->fresh(['product', 'package']) ?? $existing;
            }

            $created = CartItem::query()->create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => $quantity,
            ])->load(['product', 'package']);

            $this->invalidateCheckoutAttempts($user);

            return $created;
        });
    }

    public function updateQuantity(User $user, int $cartItemId, int $quantity): ?CartItem
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be at least 1. Remove the item instead.',
            ]);
        }

        $result = DB::transaction(function () use ($user, $cartItemId, $quantity): ?array {
            $item = $this->findOwnedItemForUpdate($user, $cartItemId);
            if ($item === null) {
                return null;
            }

            $availability = $this->resolveAvailability($item);
            if (in_array($availability, [
                CartItemAvailability::ProductUnavailable,
                CartItemAvailability::PackageUnavailable,
                CartItemAvailability::OutOfStock,
            ], true) && $quantity > $item->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'This item is unavailable. You can remove it, but cannot increase the quantity.',
                ]);
            }

            if ($availability === CartItemAvailability::Available) {
                $this->assertPurchasableProductPackage((int) $item->product_id, (int) $item->product_package_id);
            }

            $limit = $item->product !== null && $item->package !== null
                ? app(CartAvailabilityService::class)->maxUnitsForLine($user, $item->product, $item->package, (int) $item->id)
                : ['max_units' => 0, 'display' => ''];
            $maxUnits = $limit['max_units'];
            $clamped = false;
            if ($quantity > $item->quantity && $quantity > $maxUnits) {
                // Increases never go past the stock; decreases are always allowed.
                $quantity = max((int) $item->quantity, $maxUnits);
                $clamped = true;
            }

            $item->quantity = $quantity;
            $item->save();

            return [
                'item' => $item->fresh(['product', 'package']),
                'clamped' => $clamped,
                'max_units' => $maxUnits,
                'display' => $limit['display'],
            ];
        });

        if ($result === null) {
            return null;
        }

        if ($result['clamped']) {
            $this->invalidateCheckoutAttempts($user);
            throw ValidationException::withMessages([
                'quantity' => 'Only '.$result['display'].' left.',
            ]);
        }

        $this->invalidateCheckoutAttempts($user);

        return $result['item'];
    }

    public function remove(User $user, int $cartItemId): bool
    {
        $removed = DB::transaction(function () use ($user, $cartItemId): bool {
            $item = $this->findOwnedItemForUpdate($user, $cartItemId);
            if ($item === null) {
                return false;
            }

            $item->delete();

            return true;
        });

        if ($removed) {
            $this->invalidateCheckoutAttempts($user);
        }

        return $removed;
    }

    private function invalidateCheckoutAttempts(User $user): void
    {
        app(CheckoutPaymentAttemptService::class)->supersedeOpenAttemptsForUser($user);
    }

    /**
     * Merge guest cart lines into the authenticated cart.
     *
     * Matching product/package rows add quantities. Invalid lines are skipped
     * without failing the whole merge.
     *
     * @param  list<array{product_id?: mixed, product_package_id?: mixed, quantity?: mixed, key?: mixed}>  $lines
     * @return array{
     *     merged: list<array{product_id: int, product_package_id: int, quantity: int, key: ?string}>,
     *     skipped: list<array{product_id: ?int, product_package_id: ?int, quantity: int, key: ?string, reason: string}>,
     *     summary: array<string, mixed>
     * }
     */
    public function mergeGuestLines(User $user, array $lines): array
    {
        $merged = [];
        $skipped = [];

        foreach ($lines as $line) {
            $productId = isset($line['product_id']) ? (int) $line['product_id'] : 0;
            $packageId = isset($line['product_package_id']) ? (int) $line['product_package_id'] : 0;
            $quantity = isset($line['quantity']) ? (int) $line['quantity'] : 0;
            $key = isset($line['key']) ? (string) $line['key'] : null;

            if ($productId < 1 || $packageId < 1 || $quantity < 1) {
                $skipped[] = [
                    'product_id' => $productId > 0 ? $productId : null,
                    'product_package_id' => $packageId > 0 ? $packageId : null,
                    'quantity' => max(0, $quantity),
                    'key' => $key,
                    'reason' => 'Invalid product, package, or quantity.',
                ];

                continue;
            }

            try {
                $this->add($user, $productId, $packageId, $quantity);
                $merged[] = [
                    'product_id' => $productId,
                    'product_package_id' => $packageId,
                    'quantity' => $quantity,
                    'key' => $key,
                ];
            } catch (ValidationException $exception) {
                $messages = collect($exception->errors())->flatten()->filter()->values();
                $skipped[] = [
                    'product_id' => $productId,
                    'product_package_id' => $packageId,
                    'quantity' => $quantity,
                    'key' => $key,
                    'reason' => $messages->first() ?: 'Item could not be merged into your cart.',
                ];
            }
        }

        return [
            'merged' => $merged,
            'skipped' => $skipped,
            'summary' => $this->summarizeForUser($user),
        ];
    }

    /**
     * Qty map keyed by storefront name / name+(pack) for JS product cards.
     *
     * @return array<string, int>
     */
    public function quantityMapForUser(User $user): array
    {
        $map = [];

        foreach ($this->itemsForUser($user) as $item) {
            $key = $this->storefrontKey($item);
            if ($key === null) {
                continue;
            }
            $map[$key] = (int) ($map[$key] ?? 0) + (int) $item->quantity;
        }

        return $map;
    }

    /**
     * The same map as quantityMapForUser(), built from already presented lines so no second cart load is needed.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, int>
     */
    public function quantityMapFromLines(array $lines): array
    {
        $map = [];

        foreach ($lines as $line) {
            $key = $line['storefront_key'] ?? null;
            if ($key === null) {
                continue;
            }
            $map[$key] = (int) ($map[$key] ?? 0) + (int) ($line['quantity'] ?? 0);
        }

        return $map;
    }

    /**
     * Map of storefront_key => cart_item.id built from already presented lines.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, int>
     */
    public function lineIdMapFromLines(array $lines): array
    {
        $map = [];

        foreach ($lines as $line) {
            $key = $line['storefront_key'] ?? null;
            $id = (int) ($line['id'] ?? 0);
            if ($key === null || $id < 1) {
                continue;
            }
            $map[$key] = $id;
        }

        return $map;
    }

    /**
     * Minimal payload for optimistic add/update/remove responses without full cart re-pricing.
     *
     * @return array{
     *     count: int,
     *     item?: array{id: int, product_id: int, product_package_id: int, quantity: int, storefront_key: ?string},
     *     limit_message?: string
     * }
     */
    public function fastItemPayload(User $user, ?CartItem $item, ?string $limitMessage = null): array
    {
        $payload = [
            'count' => $this->totalQuantityForUser($user),
        ];

        if ($item !== null) {
            $payload['item'] = [
                'id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'product_package_id' => (int) $item->product_package_id,
                'quantity' => (int) $item->quantity,
                'storefront_key' => $this->storefrontKey($item),
            ];
        }

        if ($limitMessage !== null && $limitMessage !== '') {
            $payload['limit_message'] = $limitMessage;
        }

        return $payload;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{
     *     amount_paise: ?int,
     *     is_free: bool,
     *     is_configured: bool,
     *     source: string,
     *     label: string
     * }|null  $delivery
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     distinct_count: int,
     *     total_quantity: int,
     *     purchasable_subtotal_paise: int,
     *     unavailable_count: int,
     *     has_unavailable: bool,
     *     minimum_order_value_paise: int,
     *     below_minimum: bool,
     *     remaining_to_minimum_paise: int,
     *     delivery_charge_paise: ?int,
     *     delivery_is_free: bool,
     *     delivery_is_configured: bool,
     *     delivery_label: string,
     *     total_payable_paise: int
     * }
     */
    public function summarizeLines(array $lines, ?array $delivery = null): array
    {
        $totalQuantity = 0;
        $purchasableSubtotal = 0;
        $unavailableCount = 0;
        $productIds = [];

        foreach ($lines as $line) {
            $qty = (int) ($line['quantity'] ?? 0);
            $totalQuantity += $qty;
            $productIds[(int) ($line['product_id'] ?? 0)] = true;

            $isPurchasable = (bool) ($line['is_purchasable'] ?? false);

            if ($isPurchasable) {
                $purchasableSubtotal += (int) ($line['line_total_paise'] ?? 0);
            } else {
                $unavailableCount++;
            }
        }

        $minimum = $this->settings->minimumOrderValuePaise();
        $delivery ??= [
            'amount_paise' => null,
            'is_free' => false,
            'is_configured' => false,
            'source' => 'Unconfigured',
            'label' => 'Pending',
        ];
        $deliveryPaise = ($delivery['is_configured'] && $delivery['amount_paise'] !== null)
            ? max(0, (int) $delivery['amount_paise'])
            : 0;

        return [
            'lines' => $lines,
            'distinct_count' => count(array_filter(array_keys($productIds))),
            'total_quantity' => $totalQuantity,
            'purchasable_subtotal_paise' => $purchasableSubtotal,
            'unavailable_count' => $unavailableCount,
            'has_unavailable' => $unavailableCount > 0,
            'minimum_order_value_paise' => $minimum,
            'below_minimum' => $purchasableSubtotal < $minimum,
            'remaining_to_minimum_paise' => max(0, $minimum - $purchasableSubtotal),
            'delivery_charge_paise' => $delivery['is_configured'] ? $delivery['amount_paise'] : null,
            'delivery_is_free' => (bool) $delivery['is_free'],
            'delivery_is_configured' => (bool) $delivery['is_configured'],
            'delivery_label' => (string) $delivery['label'],
            'total_payable_paise' => $purchasableSubtotal + $deliveryPaise,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentLine(CartItem $item, ?array $liveDeals = null): array
    {
        $product = $item->product;
        $package = $item->package;
        $availability = $this->resolveAvailability($item);
        $maxUnits = ($product !== null && $package !== null)
            ? $this->maxPurchasableUnitsFor($product, $package)
            : 0;
        $quantity = (int) $item->quantity;
        $pricing = $this->resolveLineUnitPricing($product, $package, $liveDeals);
        $unitPrice = $pricing['unit_paise'] ?? null;
        $regularUnitPrice = $pricing['regular_unit_paise'] ?? null;
        $isDeal = $pricing !== null && $pricing['deal_row'] !== null;
        $priceVisible = $unitPrice !== null
            && $product !== null
            && $package !== null
            && ! in_array($availability, [
                CartItemAvailability::ProductUnavailable,
                CartItemAvailability::PackageUnavailable,
            ], true);
        $lineTotal = $priceVisible
            ? ((int) $unitPrice * $quantity)
            : null;
        $overLimit = $maxUnits > 0 && $quantity > $maxUnits;
        $atLimit = $maxUnits > 0 && $quantity >= $maxUnits;
        $isPurchasable = $availability === CartItemAvailability::Available && ! $overLimit;
        $stockMessage = null;
        if ($availability === CartItemAvailability::Available && $atLimit) {
            $stockMessage = "Only {$maxUnits} units are available.";
        } elseif ($availability === CartItemAvailability::OutOfStock) {
            $stockMessage = $availability->explanation();
        } elseif (! $availability->isPurchasable()) {
            $stockMessage = $availability->explanation();
        }

        $imagePath = $product?->primaryImage?->path;
        $imageUrl = $this->catalogue->publicImageUrl($imagePath) ?? StorefrontCatalogueService::FALLBACK_IMAGE;

        return [
            'id' => $item->id,
            'cart_id' => $item->cart_id,
            'product_id' => $item->product_id,
            'product_package_id' => $item->product_package_id,
            'quantity' => $quantity,
            'max_quantity' => $maxUnits,
            'name' => $product?->name ?? 'Unavailable product',
            'slug' => $product?->slug,
            'category' => $product?->category?->name,
            'package_label' => $package?->label() ?? 'Unavailable package',
            'unit_price_paise' => $unitPrice !== null ? (int) $unitPrice : null,
            'regular_unit_price_paise' => $regularUnitPrice !== null ? (int) $regularUnitPrice : null,
            'is_deal' => $isDeal,
            'line_total_paise' => $lineTotal,
            'image_url' => $imageUrl,
            'availability' => $availability,
            'availability_value' => $availability->value,
            'availability_label' => $availability->label(),
            'availability_explanation' => $stockMessage ?? $availability->explanation(),
            'availability_message' => $stockMessage,
            'is_purchasable' => $isPurchasable,
            'can_increase' => $availability === CartItemAvailability::Available && $quantity < $maxUnits,
            'storefront_key' => $this->storefrontKey($item),
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
            'created_at_display' => $item->created_at?->format('d M Y H:i'),
            'updated_at_display' => $item->updated_at?->format('d M Y H:i'),
        ];
    }

    public function resolveAvailability(CartItem $item): CartItemAvailability
    {
        $product = $item->product;
        $package = $item->package;

        if ($product === null) {
            return CartItemAvailability::ProductUnavailable;
        }

        $isPublishable = $product->relationLoaded('category')
            ? ($product->is_active && ($product->category?->is_active ?? false))
            : Product::query()->publishable()->whereKey($product->id)->exists();

        if (! $isPublishable) {
            return CartItemAvailability::ProductUnavailable;
        }

        if ($package === null || (int) $package->product_id !== (int) $product->id) {
            return CartItemAvailability::PackageUnavailable;
        }

        $availableMilli = $this->availableStockMilliForProduct($product);
        if ($availableMilli <= 0) {
            return CartItemAvailability::OutOfStock;
        }

        return CartItemAvailability::Available;
    }

    public function maxPurchasableUnitsFor(?Product $product, ?ProductPackage $package): int
    {
        if ($product === null || $package === null) {
            return 0;
        }

        $packageMilli = QuantityScale::fromDb($package->quantity);
        if ($packageMilli <= 0) {
            return 0;
        }

        $availableMilli = $this->availableStockMilliForProduct($product);
        if ($availableMilli <= 0) {
            return 0;
        }

        return intdiv($availableMilli, $packageMilli);
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function assertPurchasableProductPackage(int $productId, int $productPackageId): array
    {
        $product = Product::query()
            ->publishable()
            ->with(['packages', 'storeInventories', 'category'])
            ->whereKey($productId)
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => 'Only published products can be added to your cart.',
            ]);
        }

        $package = ProductPackage::query()
            ->whereKey($productPackageId)
            ->where('product_id', $product->id)
            ->first();

        if ($package === null) {
            throw ValidationException::withMessages([
                'product_package_id' => 'The selected package does not belong to this product.',
            ]);
        }

        return [$product, $package];
    }

    private function findOwnedItemForUpdate(User $user, int $cartItemId): ?CartItem
    {
        $cart = Cart::query()->where('user_id', $user->id)->lockForUpdate()->first();
        if ($cart === null) {
            return null;
        }

        $item = CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereKey($cartItemId)
            ->with(['product.category', 'product.primaryImage', 'product.storeInventories', 'package'])
            ->lockForUpdate()
            ->first();

        if ($item === null) {
            return null;
        }

        if ($item->committed_order_id !== null) {
            throw ValidationException::withMessages([
                'cart_item' => 'This cart line is already committed to an unpaid order and cannot be changed.',
            ]);
        }

        return $item;
    }

    private function loadItemsQuery(int $cartId)
    {
        return CartItem::query()
            ->where('cart_id', $cartId)
            ->whereNull('committed_order_id')
            ->with([
                'product' => static function ($query): void {
                    $query->with([
                        'category:id,name,slug,is_active',
                        'primaryImage',
                        'storeInventories',
                    ]);
                },
                'package',
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
    }

    private function availableStockMilliForProduct(Product $product): int
    {
        $inventories = $product->relationLoaded('storeInventories')
            ? $product->storeInventories
            : StoreInventory::query()->where('product_id', $product->id)->get();

        $total = 0;
        foreach ($inventories as $inventory) {
            if (! $inventory->is_active) {
                continue;
            }
            $total += $inventory->availableMilli();
        }

        return $total;
    }

    private function storefrontKey(CartItem $item): ?string
    {
        $product = $item->product;
        $package = $item->package;
        if ($product === null || $package === null) {
            return null;
        }

        if ($package->is_default) {
            return $product->name;
        }

        return $product->name.' ('.$package->label().')';
    }
}
