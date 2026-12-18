<?php

namespace App\Services;

use App\Models\LastMinuteAddition;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LastMinuteAdditionService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     product_id: int,
     *     display_order?: int,
     *     is_active?: bool,
     *     starts_at: mixed,
     *     ends_at: mixed
     * }  $data
     */
    public function create(User $actor, array $data): LastMinuteAddition
    {
        return DB::transaction(function () use ($actor, $data): LastMinuteAddition {
            $product = Product::query()->whereKey((int) $data['product_id'])->lockForUpdate()->firstOrFail();
            $startsAt = CarbonImmutable::parse($data['starts_at']);
            $endsAt = CarbonImmutable::parse($data['ends_at']);
            $this->assertWindow($startsAt, $endsAt);

            if (LastMinuteAddition::query()->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages([
                    'product_id' => 'This product already has a Last-Minute Addition configuration.',
                ]);
            }

            $row = LastMinuteAddition::query()->create([
                'product_id' => $product->id,
                'display_order' => (int) ($data['display_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log(
                action: 'last_minute_addition.created',
                subject: $row,
                targetLabel: $product->name,
                newState: [
                    'product_id' => $product->id,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $endsAt->toIso8601String(),
                ],
            );

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, LastMinuteAddition $addition, array $data): LastMinuteAddition
    {
        return DB::transaction(function () use ($actor, $addition, $data): LastMinuteAddition {
            $locked = LastMinuteAddition::query()->whereKey($addition->id)->lockForUpdate()->firstOrFail();

            $startsAt = CarbonImmutable::parse($data['starts_at'] ?? $locked->starts_at);
            $endsAt = CarbonImmutable::parse($data['ends_at'] ?? $locked->ends_at);
            $this->assertWindow($startsAt, $endsAt);

            if (array_key_exists('product_id', $data) && (int) $data['product_id'] !== (int) $locked->product_id) {
                throw ValidationException::withMessages([
                    'product_id' => 'Last-Minute Addition product cannot be changed; create a new row instead.',
                ]);
            }

            $locked->fill([
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $locked->display_order,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'updated_by' => $actor->id,
            ])->save();

            $this->auditLogger->log(
                action: 'last_minute_addition.updated',
                subject: $locked,
                targetLabel: (string) $locked->product_id,
                newState: [
                    'is_active' => $locked->is_active,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $endsAt->toIso8601String(),
                ],
            );

            return $locked->fresh(['product']) ?? $locked;
        });
    }

    public function moveOrder(User $actor, int $additionId, string $direction): void
    {
        DB::transaction(function () use ($actor, $additionId, $direction): void {
            $ordered = LastMinuteAddition::query()
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $index = $ordered->search(static fn (LastMinuteAddition $row): bool => $row->id === $additionId);
            if ($index === false) {
                return;
            }

            $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
            if (! isset($ordered[$swapIndex])) {
                return;
            }

            $items = $ordered->all();
            $temp = $items[$index];
            $items[$index] = $items[$swapIndex];
            $items[$swapIndex] = $temp;

            foreach ($items as $seq => $item) {
                $item->update([
                    'display_order' => $seq + 1,
                    'updated_by' => $actor->id,
                ]);
            }
        });

        $this->auditLogger->log(
            action: 'last_minute_addition.reordered',
            subject: LastMinuteAddition::query()->find($additionId),
            targetLabel: (string) $additionId,
            newState: ['direction' => $direction],
        );
    }

    /**
     * @return Collection<int, LastMinuteAddition>
     */
    public function activeOffers(?\DateTimeInterface $now = null): Collection
    {
        $now = $now ?? now();

        return LastMinuteAddition::query()
            ->with('product')
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (LastMinuteAddition $row): bool => $row->product !== null && $row->product->is_active)
            ->values();
    }

    /**
     * Storefront-ready LMA cards for cart merchandising.
     *
     * @param  list<int>  $excludeProductIds
     * @return list<array<string, mixed>>
     */
    public function presentForCart(
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        array $excludeProductIds = [],
        ?\DateTimeInterface $now = null,
    ): array {
        $excluded = array_map('intval', $excludeProductIds);

        $eligible = [];
        foreach ($this->activeOffers($now) as $offer) {
            if (in_array((int) $offer->product_id, $excluded, true)) {
                continue;
            }

            $evaluation = $this->evaluateStorefrontEligibility($offer, $carts);
            if ($evaluation['product'] !== null) {
                $eligible[] = $evaluation['product'];
            }
        }

        $liveDeals = app(DealCampaignService::class)->liveDealsForProducts($eligible);

        return array_map(function (Product $product) use ($catalogue, $liveDeals): array {
            $package = $product->packages->firstWhere('is_default', true) ?? $product->packages->first();
            $payload = $catalogue->toCardPayload($product, $liveDeals);
            $payload['productId'] = $product->id;
            $payload['defaultPackageId'] = $package?->id;

            return $payload;
        }, $eligible);
    }

    /**
     * Whether an offer can be shown on the storefront right now, with the reason when it cannot.
     *
     * A Last-Minute Addition can be scheduled and active yet still hidden because the product
     * is unpublished, has no package, or has no purchasable stock.
     *
     * @return array{product: ?Product, reason: ?string}
     */
    public function evaluateStorefrontEligibility(LastMinuteAddition $offer, CartService $carts): array
    {
        $product = Product::query()
            ->with(['category', 'primaryImage', 'images', 'packages', 'storeInventories'])
            ->whereKey($offer->product_id)
            ->first();

        if ($product === null || ! $product->is_active) {
            return ['product' => null, 'reason' => 'Product is inactive'];
        }

        if (! ($product->category?->is_active ?? false)) {
            return ['product' => null, 'reason' => 'Category is inactive'];
        }

        $package = $product->packages->firstWhere('is_default', true) ?? $product->packages->first();
        if ($package === null) {
            return ['product' => null, 'reason' => 'No package configured'];
        }

        if ($carts->maxPurchasableUnitsFor($product, $package) < 1) {
            return ['product' => null, 'reason' => 'Out of stock'];
        }

        return ['product' => $product, 'reason' => null];
    }

    /**
     * Merge LMA product into cart lines (never duplicate product_id).
     *
     * @param  list<array{product_id: int, qty_milli: int}>  $cartItems
     * @return list<array{product_id: int, qty_milli: int}>
     */
    public function mergeIntoCart(array $cartItems, int $productId, int $qtyMilli, ?\DateTimeInterface $now = null): array
    {
        if ($qtyMilli <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be positive.',
            ]);
        }

        $offer = LastMinuteAddition::query()
            ->with('product')
            ->where('product_id', $productId)
            ->first();

        if ($offer === null || ! $offer->isWindowOpen($now)) {
            throw ValidationException::withMessages([
                'product_id' => 'This Last-Minute Addition is not currently available.',
            ]);
        }

        if ($offer->product === null || ! $offer->product->is_active) {
            throw ValidationException::withMessages([
                'product_id' => 'Product is not available.',
            ]);
        }

        $merged = false;
        foreach ($cartItems as $index => $item) {
            if ((int) $item['product_id'] === $productId) {
                $cartItems[$index]['qty_milli'] = (int) $item['qty_milli'] + $qtyMilli;
                $merged = true;
                break;
            }
        }

        if (! $merged) {
            $cartItems[] = [
                'product_id' => $productId,
                'qty_milli' => $qtyMilli,
            ];
        }

        return array_values($cartItems);
    }

    private function assertWindow(CarbonImmutable $startsAt, CarbonImmutable $endsAt): void
    {
        if ($endsAt <= $startsAt) {
            throw ValidationException::withMessages([
                'ends_at' => 'Last-Minute Addition end must be after start.',
            ]);
        }
    }
}
