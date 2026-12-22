<?php

namespace App\Services;

use App\Enums\CartGiftClaimStatus;
use App\Enums\UnitOfMeasure;
use App\Exceptions\CartStockException;
use App\Models\Cart;
use App\Models\CartGiftClaim;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Support\QuantityScale;
use Illuminate\Support\Collection;

/**
 * The single stock rule for a cart, used by the cart, checkout, add-to-cart and the pay-time server check.
 *
 * It mirrors what InventoryService::reserveStorefrontOrder does after payment: demand is merged per product
 * (package lines, weekly basket components and free gifts) and compared with the available stock
 * (on hand minus reserved, active rows only) of the store the order would be reserved at. When no store
 * would be auto-assigned the combined stock of all active stores is used, as the cart always did.
 */
class CartAvailabilityService
{
    public const STATUS_OK = 'ok';

    public const STATUS_LIMITED = 'limited';

    public const STATUS_OUT_OF_STOCK = 'out_of_stock';

    public const HINT = 'Reduce or remove the marked items to continue';

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly AssignmentEligibilityService $eligibility,
    ) {}

    /**
     * Per-line availability for a customer's cart.
     *
     * @return array{
     *     lines: array<int, array{
     *         cart_item_id: int,
     *         product_id: int,
     *         product_package_id: int,
     *         product_name: string,
     *         package_label: string,
     *         requested_units: int,
     *         available_units: int,
     *         max_units: int,
     *         available_display: string,
     *         status: string,
     *         message: string,
     *         is_blocking: bool,
     *         can_increase: bool
     *     }>,
     *     shortfalls: list<string>,
     *     has_blocking: bool,
     *     messages: list<string>
     * }
     */
    public function checkForUser(User $user, ?ServiceArea $serviceArea = null): array
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return $this->emptyResult();
        }

        return $this->checkCart($cart, $serviceArea ?? $this->defaultServiceArea($user));
    }

    /**
     * @return array{
     *     lines: array<int, array<string, mixed>>,
     *     shortfalls: list<string>,
     *     has_blocking: bool,
     *     messages: list<string>
     * }
     */
    public function checkCart(Cart $cart, ?ServiceArea $serviceArea = null): array
    {
        $items = CartItem::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->with(['product', 'package'])
            ->orderBy('id')
            ->get();

        $fixedDemand = $this->fixedDemandMilli($cart);
        $productIds = array_values(array_unique(array_merge(
            $items->pluck('product_id')->map(static fn ($id): int => (int) $id)->all(),
            array_keys($fixedDemand),
        )));

        if ($productIds === []) {
            return $this->emptyResult();
        }

        $stock = $this->stockMilliByProduct($productIds, $this->reservationStoreFor($serviceArea));
        $names = Product::query()->whereIn('id', $productIds)->pluck('name', 'id');

        $remaining = $stock;
        $shortfalls = [];
        foreach ($fixedDemand as $productId => $needMilli) {
            if ($needMilli > ($remaining[$productId] ?? 0)) {
                $shortfalls[] = ($names[$productId] ?? 'An item').' (weekly basket or free gift): '.$this->shortMessage($stock[$productId] ?? 0, null);
            }
            $remaining[$productId] = max(0, ($remaining[$productId] ?? 0) - $needMilli);
        }

        $lines = [];
        foreach ($items as $item) {
            $product = $item->product;
            $package = $item->package;
            if ($product === null || $package === null) {
                continue;
            }

            $productId = (int) $product->id;
            $packMilli = QuantityScale::fromDb($package->quantity);
            if ($packMilli < 1) {
                continue;
            }

            $quantity = (int) $item->quantity;
            $needMilli = $packMilli * $quantity;
            $availableMilli = max(0, $remaining[$productId] ?? 0);
            $availableUnits = intdiv($availableMilli, $packMilli);
            $unit = $package->unit_of_measure;

            if ($needMilli <= $availableMilli) {
                $status = self::STATUS_OK;
                $remaining[$productId] = $availableMilli - $needMilli;
            } elseif ($availableUnits > 0) {
                $status = self::STATUS_LIMITED;
                $remaining[$productId] = $availableMilli - ($availableUnits * $packMilli);
            } else {
                $status = self::STATUS_OUT_OF_STOCK;
            }

            $lines[(int) $item->id] = [
                'cart_item_id' => (int) $item->id,
                'product_id' => $productId,
                'product_package_id' => (int) $package->id,
                'product_name' => (string) $product->name,
                'package_label' => $package->label(),
                'requested_units' => $quantity,
                'available_units' => $availableUnits,
                'max_units' => $availableUnits,
                'available_display' => $this->display($availableMilli, $unit),
                'status' => $status,
                'message' => '',
                'is_blocking' => $status !== self::STATUS_OK,
                'can_increase' => false,
                '_pack_milli' => $packMilli,
                '_available_milli' => $availableMilli,
                '_unit' => $unit,
            ];
        }

        foreach ($lines as $id => $line) {
            $spare = max(0, $remaining[$line['product_id']] ?? 0);
            $packMilli = $line['_pack_milli'];
            $unit = $line['_unit'];

            if ($line['status'] === self::STATUS_OK) {
                $line['can_increase'] = $spare >= $packMilli;
                $line['max_units'] = $line['requested_units'] + intdiv($spare, $packMilli);
                $line['message'] = $line['can_increase']
                    ? 'In stock'
                    : $this->shortMessage(($packMilli * $line['requested_units']) + $spare, $unit);
            } elseif ($line['status'] === self::STATUS_LIMITED) {
                $line['message'] = $this->shortMessage($line['_available_milli'], $unit);
            } else {
                $line['message'] = $line['_available_milli'] > 0
                    ? $this->shortMessage($line['_available_milli'], $unit).' — less than one '.$line['package_label'].' pack. Remove this item.'
                    : 'Out of stock';
            }

            unset($line['_pack_milli'], $line['_available_milli'], $line['_unit']);
            $lines[$id] = $line;
        }

        $messages = [];
        foreach ($lines as $line) {
            if ($line['is_blocking']) {
                $messages[] = $line['product_name'].' ('.$line['package_label'].'): '.$line['message'];
            }
        }
        foreach ($shortfalls as $shortfall) {
            $messages[] = $shortfall;
        }

        return [
            'lines' => $lines,
            'shortfalls' => $shortfalls,
            'has_blocking' => $messages !== [],
            'messages' => $messages,
        ];
    }

    /**
     * Hard server check used right before a payment attempt is created.
     *
     * @throws CartStockException
     */
    public function assertCartPayable(User $user, ?ServiceArea $serviceArea): void
    {
        $result = $this->checkForUser($user, $serviceArea);
        if (! $result['has_blocking']) {
            return;
        }

        throw CartStockException::forLines(
            array_values($result['lines']),
            implode(' ', array_map(static fn (string $line): string => rtrim($line, '.').'.', $result['messages'])).' '.self::HINT.'.',
        );
    }

    /**
     * How many packs of a package one cart line may hold, given every other line of the cart.
     *
     * @return array{max_units: int, available_milli: int, display: string, has_stock: bool}
     */
    public function maxUnitsForLine(User $user, Product $product, ProductPackage $package, ?int $excludeCartItemId = null): array
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        $serviceArea = $this->defaultServiceArea($user);
        $productId = (int) $product->id;
        $stock = $this->stockMilliByProduct([$productId], $this->reservationStoreFor($serviceArea))[$productId] ?? 0;

        $others = 0;
        if ($cart !== null) {
            $others += $this->fixedDemandMilli($cart)[$productId] ?? 0;

            $otherItems = CartItem::query()
                ->where('cart_id', $cart->id)
                ->whereNull('committed_order_id')
                ->where('product_id', $productId)
                ->when($excludeCartItemId !== null, static fn ($query) => $query->whereKeyNot($excludeCartItemId))
                ->with('package')
                ->get();

            foreach ($otherItems as $other) {
                $others += QuantityScale::fromDb($other->package?->quantity) * (int) $other->quantity;
            }
        }

        $availableMilli = max(0, $stock - $others);
        $packMilli = QuantityScale::fromDb($package->quantity);

        return [
            'max_units' => $packMilli > 0 ? intdiv($availableMilli, $packMilli) : 0,
            'available_milli' => $availableMilli,
            'display' => $this->display($availableMilli, $package->unit_of_measure),
            'has_stock' => $stock > 0,
        ];
    }

    /**
     * The store payment fulfilment would reserve at: the first auto-assign store of the service area
     * (OrderPaymentService::runPostPaymentFulfillment). Null means stock is not pinned to one store.
     */
    public function reservationStoreFor(?ServiceArea $serviceArea): ?LocalStore
    {
        if ($serviceArea === null) {
            return null;
        }

        $storeAuto = $this->settings->isAutoAssignStoreEnabled();
        $partnerAuto = ! $storeAuto && $this->settings->isAutoAssignDeliveryPartnerEnabled();
        if (! $storeAuto && ! $partnerAuto) {
            return null;
        }

        return $this->eligibility->eligibleStoresForAutoAssign($serviceArea)->first();
    }

    public function defaultServiceArea(User $user): ?ServiceArea
    {
        // Queried directly so no relation is cached on the user (addresses can change within a request).
        return CustomerAddress::query()
            ->whereIn('customer_profile_id', CustomerProfile::query()->where('user_id', $user->id)->select('id'))
            ->where('is_default', true)
            ->where('is_active', true)
            ->with('serviceArea')
            ->first()
            ?->serviceArea;
    }

    /**
     * "Only 22 kg left" style text for a stock quantity.
     */
    public function shortMessage(int $milli, ?UnitOfMeasure $unit): string
    {
        return 'Only '.$this->display($milli, $unit).' left';
    }

    public function display(int $milli, ?UnitOfMeasure $unit): string
    {
        return trim(QuantityScale::formatDisplay($milli, $unit).' '.($unit?->shortLabel() ?? ''));
    }

    /**
     * Demand that is not a plain package line: weekly basket components and claimed free gifts.
     *
     * @return array<int, int>
     */
    private function fixedDemandMilli(Cart $cart): array
    {
        $demand = [];

        $baskets = CartWeeklyBasketLine::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->get();

        foreach ($baskets as $line) {
            $components = is_array($line->components_snapshot) ? $line->components_snapshot : [];
            foreach ($components as $component) {
                if (! is_array($component)) {
                    continue;
                }

                $productId = (int) ($component['product_id'] ?? 0);
                $packMilli = (int) ($component['package_quantity_milli'] ?? 0);
                if ($packMilli < 1 && ! empty($component['product_package_id'])) {
                    $package = ProductPackage::query()->find((int) $component['product_package_id']);
                    $packMilli = $package !== null ? QuantityScale::fromDb($package->quantity) : 0;
                }

                $this->addDemand($demand, $productId, $packMilli * (int) ($component['quantity'] ?? 0) * (int) $line->quantity);
            }
        }

        $gifts = CartGiftClaim::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->where('status', CartGiftClaimStatus::Claimed)
            ->with('package')
            ->get();

        foreach ($gifts as $claim) {
            $this->addDemand($demand, (int) $claim->product_id, QuantityScale::fromDb($claim->package?->quantity));
        }

        return $demand;
    }

    /**
     * @param  array<int, int>  $demand
     */
    private function addDemand(array &$demand, int $productId, int $milli): void
    {
        if ($productId < 1 || $milli <= 0) {
            return;
        }

        $demand[$productId] = ($demand[$productId] ?? 0) + $milli;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    private function stockMilliByProduct(array $productIds, ?LocalStore $store): array
    {
        $stock = array_fill_keys($productIds, 0);

        /** @var Collection<int, StoreInventory> $inventories */
        $inventories = StoreInventory::query()
            ->whereIn('product_id', $productIds)
            ->where('is_active', true)
            ->when($store !== null, static fn ($query) => $query->where('local_store_id', $store?->id))
            ->get();

        foreach ($inventories as $inventory) {
            $stock[(int) $inventory->product_id] += $inventory->availableMilli();
        }

        return $stock;
    }

    /**
     * @return array{lines: array<int, array<string, mixed>>, shortfalls: list<string>, has_blocking: bool, messages: list<string>}
     */
    private function emptyResult(): array
    {
        return ['lines' => [], 'shortfalls' => [], 'has_blocking' => false, 'messages' => []];
    }
}
