<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Models\WeeklyBasketItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeeklyBasketService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CartService $carts,
        private readonly StorefrontCatalogueService $catalogue,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     description?: ?string,
     *     starts_at: \DateTimeInterface|string,
     *     ends_at: \DateTimeInterface|string,
     *     is_active?: bool,
     *     display_order?: int,
     *     mrp_paise?: int,
     *     selling_price_paise?: int,
     *     prices_manual?: bool,
     *     items: list<array{product_id: int, product_package_id: int, quantity: int, display_order?: int}>
     * }  $data
     */
    public function createBasket(User $actor, array $data): WeeklyBasket
    {
        return DB::transaction(function () use ($actor, $data): WeeklyBasket {
            $items = $this->normalizeItems($data['items'] ?? []);
            $calculated = $this->calculateTotalsFromItems($items);
            $pricesManual = (bool) ($data['prices_manual'] ?? false);
            $mrp = array_key_exists('mrp_paise', $data) ? max(0, (int) $data['mrp_paise']) : $calculated['mrp_paise'];
            $sell = array_key_exists('selling_price_paise', $data)
                ? max(0, (int) $data['selling_price_paise'])
                : $calculated['selling_paise'];

            if (! $pricesManual) {
                $mrp = $calculated['mrp_paise'];
                $sell = $calculated['selling_paise'];
            }

            $this->assertSchedule($data['starts_at'], $data['ends_at']);
            $this->assertFinalPrices($mrp, $sell);

            $basket = WeeklyBasket::query()->create([
                'name' => trim((string) $data['name']),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'calculated_mrp_paise' => $calculated['mrp_paise'],
                'calculated_selling_paise' => $calculated['selling_paise'],
                'mrp_paise' => $mrp,
                'selling_price_paise' => $sell,
                'prices_manual' => $pricesManual,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncItems($basket, $items);

            $this->auditLogger->log(
                action: 'weekly_basket.created',
                subject: $basket,
                targetLabel: $basket->name,
                newState: [
                    'selling_price_paise' => $basket->selling_price_paise,
                    'mrp_paise' => $basket->mrp_paise,
                    'item_count' => count($items),
                    'is_active' => $basket->is_active,
                ],
            );

            return $basket->fresh(['items.product', 'items.package']) ?? $basket;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBasket(User $actor, WeeklyBasket $basket, array $data): WeeklyBasket
    {
        return DB::transaction(function () use ($actor, $basket, $data): WeeklyBasket {
            $locked = WeeklyBasket::query()->whereKey($basket->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->only([
                'name', 'description', 'starts_at', 'ends_at', 'is_active', 'display_order',
                'calculated_mrp_paise', 'calculated_selling_paise', 'mrp_paise', 'selling_price_paise', 'prices_manual',
            ]);

            $items = array_key_exists('items', $data)
                ? $this->normalizeItems($data['items'])
                : $locked->items()->get(['product_id', 'product_package_id', 'quantity', 'display_order'])
                    ->map(fn (WeeklyBasketItem $item): array => [
                        'product_id' => (int) $item->product_id,
                        'product_package_id' => (int) $item->product_package_id,
                        'quantity' => (int) $item->quantity,
                        'display_order' => (int) $item->display_order,
                    ])
                    ->all();

            $calculated = $this->calculateTotalsFromItems($items);
            $pricesManual = array_key_exists('prices_manual', $data)
                ? (bool) $data['prices_manual']
                : (bool) $locked->prices_manual;

            $mrp = array_key_exists('mrp_paise', $data) ? max(0, (int) $data['mrp_paise']) : (int) $locked->mrp_paise;
            $sell = array_key_exists('selling_price_paise', $data)
                ? max(0, (int) $data['selling_price_paise'])
                : (int) $locked->selling_price_paise;

            if (! $pricesManual) {
                $mrp = $calculated['mrp_paise'];
                $sell = $calculated['selling_paise'];
            }

            $startsAt = $data['starts_at'] ?? $locked->starts_at;
            $endsAt = $data['ends_at'] ?? $locked->ends_at;
            $this->assertSchedule($startsAt, $endsAt);
            $this->assertFinalPrices($mrp, $sell);

            $locked->fill([
                'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $locked->name,
                'description' => array_key_exists('description', $data)
                    ? (filled($data['description']) ? trim((string) $data['description']) : null)
                    : $locked->description,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $locked->display_order,
                'calculated_mrp_paise' => $calculated['mrp_paise'],
                'calculated_selling_paise' => $calculated['selling_paise'],
                'mrp_paise' => $mrp,
                'selling_price_paise' => $sell,
                'prices_manual' => $pricesManual,
                'updated_by' => $actor->id,
            ])->save();

            if (array_key_exists('items', $data)) {
                $this->syncItems($locked, $items);
            }

            $this->auditLogger->log(
                action: 'weekly_basket.updated',
                subject: $locked,
                targetLabel: $locked->name,
                previousState: $previous,
                newState: $locked->only([
                    'name', 'description', 'starts_at', 'ends_at', 'is_active', 'display_order',
                    'calculated_mrp_paise', 'calculated_selling_paise', 'mrp_paise', 'selling_price_paise', 'prices_manual',
                ]),
            );

            return $locked->fresh(['items.product', 'items.package']) ?? $locked;
        });
    }

    public function deactivateBasket(User $actor, WeeklyBasket $basket): WeeklyBasket
    {
        return $this->updateBasket($actor, $basket, ['is_active' => false]);
    }

    /**
     * Soft-delete preference: block hard delete when cart lines exist.
     */
    public function deleteBasket(User $actor, WeeklyBasket $basket): void
    {
        DB::transaction(function () use ($basket): void {
            $locked = WeeklyBasket::query()->whereKey($basket->id)->lockForUpdate()->firstOrFail();
            if ($locked->cartLines()->exists()) {
                throw ValidationException::withMessages([
                    'basket' => 'This basket is referenced by customer carts. Deactivate it instead of deleting.',
                ]);
            }

            $locked->items()->delete();
            $locked->delete();

            $this->auditLogger->log(
                action: 'weekly_basket.deleted',
                subject: $locked,
                targetLabel: $locked->name,
                previousState: ['id' => $locked->id, 'name' => $locked->name],
            );
        });
    }

    /**
     * Storefront-visible baskets for the home section.
     *
     * @return list<array<string, mixed>>
     */
    public function presentForStorefront(?\DateTimeInterface $now = null): array
    {
        $now = $now ?? now();

        return $this->activeBaskets($now)
            ->map(fn (WeeklyBasket $basket): ?array => $this->toStorefrontPayload($basket))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, WeeklyBasket>
     */
    public function activeBaskets(?\DateTimeInterface $now = null): Collection
    {
        $now = $now ?? now();

        return WeeklyBasket::query()
            ->with([
                'items' => fn ($q) => $q->orderBy('display_order')->orderBy('id'),
                'items.product.primaryImage',
                'items.product.images',
                'items.product.category',
                'items.product.storeInventories',
                'items.package',
            ])
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
    }

    public function addToCart(User $user, int $basketId, int $quantity = 1): CartWeeklyBasketLine
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be at least 1.',
            ]);
        }

        return DB::transaction(function () use ($user, $basketId, $quantity): CartWeeklyBasketLine {
            $basket = WeeklyBasket::query()
                ->with(['items.product.storeInventories', 'items.package', 'items.product.category', 'items.product.primaryImage'])
                ->whereKey($basketId)
                ->lockForUpdate()
                ->first();

            if ($basket === null || ! $basket->isWindowOpen()) {
                throw ValidationException::withMessages([
                    'basket' => 'That weekly basket is not currently available.',
                ]);
            }

            $components = $this->assertPurchasableComponents($basket);
            $this->assertStockForBasketQuantity($basket, $components, $quantity, $user);

            $cart = $this->carts->getOrCreateCart($user);
            $cart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();

            $existing = CartWeeklyBasketLine::query()
                ->where('cart_id', $cart->id)
                ->where('weekly_basket_id', $basket->id)
                ->whereNull('committed_order_id')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $nextQty = (int) $existing->quantity + $quantity;
                $this->assertStockForBasketQuantity($basket, $components, $nextQty, $user, excludeExistingBasketLine: true);
                $existing->quantity = $nextQty;
                $existing->save();
                app(CheckoutPaymentAttemptService::class)->supersedeOpenAttemptsForUser($user);

                return $existing->fresh() ?? $existing;
            }

            $created = CartWeeklyBasketLine::query()->create([
                'cart_id' => $cart->id,
                'weekly_basket_id' => $basket->id,
                'quantity' => $quantity,
                'name_snapshot' => $basket->name,
                'selling_price_paise_snapshot' => (int) $basket->selling_price_paise,
                'mrp_paise_snapshot' => (int) $basket->mrp_paise,
                'components_snapshot' => $components,
            ]);
            app(CheckoutPaymentAttemptService::class)->supersedeOpenAttemptsForUser($user);

            return $created;
        });
    }

    public function updateCartBasketQuantity(User $user, int $lineId, int $quantity): ?CartWeeklyBasketLine
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be at least 1. Remove the basket instead.',
            ]);
        }

        return DB::transaction(function () use ($user, $lineId, $quantity): ?CartWeeklyBasketLine {
            $cart = $this->carts->getOrCreateCart($user);
            $line = CartWeeklyBasketLine::query()
                ->where('cart_id', $cart->id)
                ->whereKey($lineId)
                ->lockForUpdate()
                ->first();

            if ($line === null) {
                return null;
            }

            if ($line->committed_order_id !== null) {
                throw ValidationException::withMessages([
                    'basket' => 'This weekly basket line is already committed to an unpaid order and cannot be changed.',
                ]);
            }

            $basket = WeeklyBasket::query()
                ->with(['items.product.storeInventories', 'items.package', 'items.product.category'])
                ->whereKey($line->weekly_basket_id)
                ->first();

            $components = is_array($line->components_snapshot) && $line->components_snapshot !== []
                ? $line->components_snapshot
                : ($basket !== null ? $this->assertPurchasableComponents($basket) : []);

            if ($basket !== null) {
                $this->assertStockForBasketQuantity($basket, $components, $quantity, $user, excludeExistingBasketLine: true);
            }

            $line->quantity = $quantity;
            $line->save();
            app(CheckoutPaymentAttemptService::class)->supersedeOpenAttemptsForUser($user);

            return $line->fresh() ?? $line;
        });
    }

    public function removeCartBasket(User $user, int $lineId): bool
    {
        $removed = DB::transaction(function () use ($user, $lineId): bool {
            $cart = $this->carts->getOrCreateCart($user);
            $line = CartWeeklyBasketLine::query()
                ->where('cart_id', $cart->id)
                ->whereKey($lineId)
                ->lockForUpdate()
                ->first();

            if ($line === null) {
                return false;
            }

            if ($line->committed_order_id !== null) {
                throw ValidationException::withMessages([
                    'basket' => 'This weekly basket line is already committed to an unpaid order and cannot be removed.',
                ]);
            }

            $line->delete();

            return true;
        });

        if ($removed) {
            app(CheckoutPaymentAttemptService::class)->supersedeOpenAttemptsForUser($user);
        }

        return $removed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function presentCartLinesForUser(User $user): array
    {
        $cart = Cart::query()->where('user_id', $user->id)->first();
        if ($cart === null) {
            return [];
        }

        return CartWeeklyBasketLine::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CartWeeklyBasketLine $line): array => $this->presentCartLine($line))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCartLine(CartWeeklyBasketLine $line): array
    {
        $qty = (int) $line->quantity;
        $unitSell = (int) $line->selling_price_paise_snapshot;
        $unitMrp = (int) $line->mrp_paise_snapshot;
        $components = is_array($line->components_snapshot) ? $line->components_snapshot : [];

        return [
            'id' => $line->id,
            'line_type' => 'weekly_basket',
            'weekly_basket_id' => $line->weekly_basket_id,
            'quantity' => $qty,
            'name' => $line->name_snapshot,
            'unit_price_paise' => $unitSell,
            'mrp_paise' => $unitMrp,
            'line_total_paise' => $unitSell * $qty,
            'line_mrp_paise' => $unitMrp * $qty,
            'savings_paise' => max(0, ($unitMrp - $unitSell) * $qty),
            'components' => $components,
            'is_purchasable' => true,
            'can_increase' => true,
            'image_url' => $this->previewImageFromComponents($components),
            'created_at' => $line->created_at?->toIso8601String(),
            'updated_at' => $line->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function toStorefrontPayload(WeeklyBasket $basket): ?array
    {
        if ($basket->items->isEmpty()) {
            return null;
        }

        try {
            $components = $this->assertPurchasableComponents($basket);
        } catch (ValidationException) {
            return null;
        }

        $previewImages = collect($components)
            ->pluck('image_url')
            ->filter()
            ->unique()
            ->take(4)
            ->values()
            ->all();

        $mrp = (int) $basket->mrp_paise;
        $sell = (int) $basket->selling_price_paise;

        return [
            'id' => $basket->id,
            'name' => $basket->name,
            'description' => (string) ($basket->description ?? ''),
            'mrp' => (int) round($mrp / 100),
            'price' => (int) round($sell / 100),
            'mrp_paise' => $mrp,
            'selling_price_paise' => $sell,
            'savings' => $mrp > $sell ? (int) round(($mrp - $sell) / 100) : null,
            'savings_paise' => max(0, $mrp - $sell),
            'preview_images' => $previewImages,
            'img' => $previewImages[0] ?? StorefrontCatalogueService::FALLBACK_IMAGE,
            'components' => $components,
            'component_count' => count($components),
            'starts_at' => $basket->starts_at?->toIso8601String(),
            'ends_at' => $basket->ends_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<array{product_id: int, product_package_id: int, quantity: int, display_order?: int}>  $items
     * @return array{mrp_paise: int, selling_paise: int}
     */
    public function calculateTotalsFromItems(array $items): array
    {
        $mrp = 0;
        $sell = 0;

        foreach ($items as $item) {
            [$product, $package] = $this->assertProductPackage(
                (int) $item['product_id'],
                (int) $item['product_package_id'],
            );
            $qty = (int) $item['quantity'];
            $mrp += ((int) $package->actual_price_paise) * $qty;
            $sell += ((int) $package->selling_price_paise) * $qty;
            unset($product);
        }

        return [
            'mrp_paise' => $mrp,
            'selling_paise' => $sell,
        ];
    }

    /**
     * @return list<array{product_id: int, product_package_id: int, quantity: int, display_order: int}>
     */
    private function normalizeItems(mixed $items): array
    {
        if (! is_array($items) || $items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to the basket.',
            ]);
        }

        $normalized = [];
        $seen = [];

        foreach (array_values($items) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $productId = (int) ($row['product_id'] ?? 0);
            $packageId = (int) ($row['product_package_id'] ?? 0);
            $quantity = (int) ($row['quantity'] ?? 0);
            if ($productId < 1 || $packageId < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Each component needs a valid product and package.',
                ]);
            }
            if ($quantity < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Component quantity must be at least 1.',
                ]);
            }

            $key = $productId.':'.$packageId;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'items' => 'Duplicate product/package rows are not allowed in a basket.',
                ]);
            }
            $seen[$key] = true;

            $this->assertProductPackage($productId, $packageId);

            $normalized[] = [
                'product_id' => $productId,
                'product_package_id' => $packageId,
                'quantity' => $quantity,
                'display_order' => (int) ($row['display_order'] ?? $index),
            ];
        }

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to the basket.',
            ]);
        }

        return $normalized;
    }

    /**
     * @param  list<array{product_id: int, product_package_id: int, quantity: int, display_order: int}>  $items
     */
    private function syncItems(WeeklyBasket $basket, array $items): void
    {
        $basket->items()->delete();

        foreach ($items as $item) {
            WeeklyBasketItem::query()->create([
                'weekly_basket_id' => $basket->id,
                'product_id' => $item['product_id'],
                'product_package_id' => $item['product_package_id'],
                'quantity' => $item['quantity'],
                'display_order' => $item['display_order'],
            ]);
        }
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function assertProductPackage(int $productId, int $packageId): array
    {
        $product = Product::query()->whereKey($productId)->first();
        if ($product === null) {
            throw ValidationException::withMessages([
                'items' => 'One of the selected products no longer exists.',
            ]);
        }

        $package = ProductPackage::query()
            ->whereKey($packageId)
            ->where('product_id', $product->id)
            ->first();

        if ($package === null) {
            throw ValidationException::withMessages([
                'items' => 'A selected package does not belong to its product.',
            ]);
        }

        return [$product, $package];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assertPurchasableComponents(WeeklyBasket $basket): array
    {
        if ($basket->items->isEmpty()) {
            throw ValidationException::withMessages([
                'basket' => 'This basket has no products configured.',
            ]);
        }

        $components = [];
        foreach ($basket->items as $item) {
            $product = $item->product;
            $package = $item->package;
            if ($product === null || $package === null) {
                throw ValidationException::withMessages([
                    'basket' => 'A basket product or package is no longer available.',
                ]);
            }

            $publishable = Product::query()->publishable()->whereKey($product->id)->exists();
            if (! $publishable || (int) $package->product_id !== (int) $product->id) {
                throw ValidationException::withMessages([
                    'basket' => 'A basket product is unpublished or its package is invalid.',
                ]);
            }

            $qty = (int) $item->quantity;
            $sell = (int) $package->selling_price_paise;
            $mrp = (int) $package->actual_price_paise;
            $imagePath = $product->primaryImage?->path ?? $product->images->first()?->path;

            $components[] = [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => $qty,
                'name' => $product->name,
                'package_label' => $package->label(),
                'selling_paise' => $sell,
                'mrp_paise' => $mrp,
                'component_selling_total_paise' => $sell * $qty,
                'component_mrp_total_paise' => $mrp * $qty,
                'image_url' => $this->catalogue->publicImageUrl($imagePath) ?? StorefrontCatalogueService::FALLBACK_IMAGE,
            ];
        }

        return $components;
    }

    /**
     * @param  list<array<string, mixed>>  $components
     */
    private function assertStockForBasketQuantity(
        WeeklyBasket $basket,
        array $components,
        int $basketQuantity,
        User $user,
        bool $excludeExistingBasketLine = false,
    ): void {
        foreach ($components as $component) {
            $product = Product::query()
                ->with(['packages', 'storeInventories', 'category'])
                ->whereKey((int) $component['product_id'])
                ->first();
            $package = $product?->packages->firstWhere('id', (int) $component['product_package_id']);
            if ($product === null || $package === null) {
                throw ValidationException::withMessages([
                    'basket' => 'A basket component is currently unavailable.',
                ]);
            }

            $needed = ((int) $component['quantity']) * $basketQuantity;
            $maxUnits = $this->carts->maxPurchasableUnitsFor($product, $package);

            $alreadyInCart = (int) CartItem::query()
                ->whereHas('cart', fn ($q) => $q->where('user_id', $user->id))
                ->where('product_id', $product->id)
                ->where('product_package_id', $package->id)
                ->sum('quantity');

            $cart = Cart::query()->where('user_id', $user->id)->first();
            if ($cart !== null) {
                $basketLines = CartWeeklyBasketLine::query()
                    ->where('cart_id', $cart->id)
                    ->when(
                        $excludeExistingBasketLine,
                        fn ($q) => $q->where('weekly_basket_id', '!=', $basket->id),
                    )
                    ->get();

                foreach ($basketLines as $basketLine) {
                    foreach ($basketLine->components_snapshot ?? [] as $existingComponent) {
                        if ((int) ($existingComponent['product_id'] ?? 0) === (int) $product->id
                            && (int) ($existingComponent['product_package_id'] ?? 0) === (int) $package->id) {
                            $alreadyInCart += ((int) ($existingComponent['quantity'] ?? 0)) * ((int) $basketLine->quantity);
                        }
                    }
                }
            }

            if ($needed + $alreadyInCart > $maxUnits) {
                throw ValidationException::withMessages([
                    'basket' => "Not enough stock for {$product->name} ({$package->label()}) in this basket.",
                ]);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $components
     */
    private function previewImageFromComponents(array $components): string
    {
        foreach ($components as $component) {
            if (! empty($component['image_url'])) {
                return (string) $component['image_url'];
            }
        }

        return StorefrontCatalogueService::FALLBACK_IMAGE;
    }

    private function assertSchedule(mixed $startsAt, mixed $endsAt): void
    {
        $start = $startsAt instanceof \DateTimeInterface
            ? $startsAt
            : Carbon::parse((string) $startsAt);
        $end = $endsAt instanceof \DateTimeInterface
            ? $endsAt
            : Carbon::parse((string) $endsAt);

        if ($end < $start) {
            throw ValidationException::withMessages([
                'ends_at' => 'End date must be on or after the start date.',
            ]);
        }
    }

    private function assertFinalPrices(int $mrpPaise, int $sellingPaise): void
    {
        if ($mrpPaise < 0 || $sellingPaise < 0) {
            throw ValidationException::withMessages([
                'selling_price_paise' => 'Basket prices must be non-negative.',
            ]);
        }
    }
}
