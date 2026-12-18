<?php

namespace App\Services;

use App\Models\DealCampaign;
use App\Models\DealCampaignProduct;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DealCampaignService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     title: string,
     *     description?: ?string,
     *     starts_at: mixed,
     *     ends_at: mixed,
     *     is_active?: bool,
     *     display_order?: int,
     *     products?: list<array{product_id: int, deal_price_paise: int, is_active?: bool, display_order?: int}>
     * }  $data
     */
    public function createCampaign(User $actor, array $data): DealCampaign
    {
        return DB::transaction(function () use ($actor, $data): DealCampaign {
            $startsAt = CarbonImmutable::parse($data['starts_at']);
            $endsAt = CarbonImmutable::parse($data['ends_at']);
            $this->assertWindow($startsAt, $endsAt);

            $campaign = DealCampaign::query()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $productIds = [];
            foreach (array_values($data['products'] ?? []) as $index => $productRow) {
                $row = $this->upsertCampaignProduct($actor, $campaign, $productRow, $index);
                $productIds[] = $row->product_id;
            }

            $this->reconcileGuardsForCampaign($campaign);

            $this->auditLogger->log(
                action: 'deal_campaign.created',
                subject: $campaign,
                targetLabel: $campaign->title,
                newState: [
                    'title' => $campaign->title,
                    'starts_at' => $campaign->starts_at?->toIso8601String(),
                    'ends_at' => $campaign->ends_at?->toIso8601String(),
                    'is_active' => $campaign->is_active,
                    'product_ids' => $productIds,
                    'products_added' => $productIds,
                    'products_removed' => [],
                ],
            );

            return $campaign->fresh(['products']) ?? $campaign;
        });
    }

    /**
     * @param  array{
     *     title?: string,
     *     description?: ?string,
     *     starts_at?: mixed,
     *     ends_at?: mixed,
     *     is_active?: bool,
     *     display_order?: int,
     *     products?: list<array{product_id: int, deal_price_paise: int, is_active?: bool, display_order?: int}>
     * }  $data
     */
    public function updateCampaign(User $actor, DealCampaign $campaign, array $data): DealCampaign
    {
        return DB::transaction(function () use ($actor, $campaign, $data): DealCampaign {
            $startsAt = CarbonImmutable::parse($data['starts_at'] ?? $campaign->starts_at);
            $endsAt = CarbonImmutable::parse($data['ends_at'] ?? $campaign->ends_at);
            $this->assertWindow($startsAt, $endsAt);

            $campaign->fill([
                'title' => $data['title'] ?? $campaign->title,
                'description' => array_key_exists('description', $data) ? $data['description'] : $campaign->description,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $campaign->is_active,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $campaign->display_order,
                'updated_by' => $actor->id,
            ])->save();

            $beforeProductIds = DealCampaignProduct::query()
                ->where('deal_campaign_id', $campaign->id)
                ->where('is_active', true)
                ->orderBy('product_id')
                ->pluck('product_id')
                ->map(fn ($id): int => (int) $id)
                ->values()
                ->all();

            $productsAdded = [];
            $productsRemoved = [];

            if (array_key_exists('products', $data)) {
                $keepProductIds = [];
                foreach (array_values($data['products']) as $index => $productRow) {
                    $row = $this->upsertCampaignProduct($actor, $campaign, $productRow, $index);
                    $keepProductIds[] = $row->product_id;
                }

                DealCampaignProduct::query()
                    ->where('deal_campaign_id', $campaign->id)
                    ->where('is_active', true)
                    ->whereNotIn('product_id', $keepProductIds)
                    ->each(function (DealCampaignProduct $row) use ($actor): void {
                        $this->deactivateProductRow($actor, $row);
                    });

                $afterProductIds = array_values(array_unique(array_map('intval', $keepProductIds)));
                sort($afterProductIds);
                $productsAdded = array_values(array_diff($afterProductIds, $beforeProductIds));
                $productsRemoved = array_values(array_diff($beforeProductIds, $afterProductIds));
            }

            $this->reconcileGuardsForCampaign($campaign->fresh() ?? $campaign);

            $this->auditLogger->log(
                action: 'deal_campaign.updated',
                subject: $campaign,
                targetLabel: $campaign->title,
                newState: [
                    'title' => $campaign->title,
                    'starts_at' => $campaign->starts_at?->toIso8601String(),
                    'ends_at' => $campaign->ends_at?->toIso8601String(),
                    'is_active' => $campaign->is_active,
                    'products_added' => $productsAdded,
                    'products_removed' => $productsRemoved,
                ],
            );

            return $campaign->fresh(['products']) ?? $campaign;
        });
    }

    /**
     * Resolve a live deal for a product at runtime (cart/checkout/order create).
     * Does not trust the guard alone — re-validates window, flags, and catalogue price.
     */
    public function resolveLiveDealForProduct(Product $product, ?\DateTimeInterface $now = null): ?DealCampaignProduct
    {
        return $this->liveDealsForProducts([$product], $now)[(int) $product->id] ?? null;
    }

    /**
     * Resolve live deals for many products with one query (storefront listings, cart lines).
     *
     * Applies the same re-validation as {@see resolveLiveDealForProduct()}: guard row, active
     * flags, campaign window (exclusive end) and a deal price strictly below catalogue price.
     *
     * @param  iterable<Product>  $products
     * @return array<int, DealCampaignProduct> keyed by product id
     */
    public function liveDealsForProducts(iterable $products, ?\DateTimeInterface $now = null): array
    {
        $now = $now ?? now();

        $byId = [];
        foreach ($products as $product) {
            $byId[(int) $product->id] = $product;
        }

        if ($byId === []) {
            return [];
        }

        $rows = DealCampaignProduct::query()
            ->with('campaign')
            ->whereIn('product_id', array_keys($byId))
            ->where('active_product_guard', 1)
            ->where('is_active', true)
            ->get();

        $live = [];
        foreach ($rows as $row) {
            $product = $byId[(int) $row->product_id] ?? null;
            if ($product === null || $row->campaign === null) {
                continue;
            }

            if (! $row->campaign->is_active || ! $row->campaign->isWindowOpen($now)) {
                continue;
            }

            if ((int) $row->deal_price_paise >= (int) $product->selling_price_paise) {
                continue;
            }

            $live[(int) $row->product_id] = $row;
        }

        return $live;
    }

    /**
     * Deal unit price for one storefront package.
     *
     * The campaign price is defined against the product's catalogue selling price. A package
     * priced at that reference price is charged exactly the deal price; any other package keeps
     * the same deal-to-catalogue ratio (half-up). Returns null when no strictly lower price results.
     *
     * @return array{regular_unit_paise: int, deal_unit_paise: int}|null
     */
    public function packageDealPrice(Product $product, ProductPackage $package, ?DealCampaignProduct $row): ?array
    {
        if ($row === null) {
            return null;
        }

        $reference = (int) $product->selling_price_paise;
        $regular = (int) $package->selling_price_paise;
        if ($reference <= 0 || $regular <= 0) {
            return null;
        }

        $dealUnit = $regular === $reference
            ? (int) $row->deal_price_paise
            : (int) round($regular * (int) $row->deal_price_paise / $reference, 0, PHP_ROUND_HALF_UP);

        if ($dealUnit <= 0 || $dealUnit >= $regular) {
            return null;
        }

        return [
            'regular_unit_paise' => $regular,
            'deal_unit_paise' => $dealUnit,
        ];
    }

    /**
     * Reconcile active_product_guard for all products touched by a campaign.
     */
    public function reconcileGuardsForCampaign(DealCampaign $campaign): void
    {
        $productIds = DealCampaignProduct::query()
            ->where('deal_campaign_id', $campaign->id)
            ->pluck('product_id')
            ->all();

        foreach ($productIds as $productId) {
            $this->reconcileGuardsForProduct((int) $productId);
        }
    }

    /**
     * Scheduled / opportunistic sweeper: clear stale guards and activate sole window-eligible rows.
     *
     * @return int Number of distinct products reconciled
     */
    public function sweepGuards(?\DateTimeInterface $now = null): int
    {
        $now = CarbonImmutable::parse($now ?? now());

        $guardedProductIds = DealCampaignProduct::query()
            ->where('active_product_guard', 1)
            ->pluck('product_id');

        $windowEligibleProductIds = DealCampaignProduct::query()
            ->where('is_active', true)
            ->whereHas('campaign', function ($q) use ($now): void {
                $q->where('is_active', true)
                    ->where('starts_at', '<=', $now)
                    ->where('ends_at', '>', $now);
            })
            ->pluck('product_id');

        $productIds = $guardedProductIds
            ->merge($windowEligibleProductIds)
            ->unique()
            ->values();

        foreach ($productIds as $productId) {
            $this->reconcileGuardsForProduct((int) $productId, $now);
        }

        return $productIds->count();
    }

    public function reconcileGuardsForProduct(int $productId, ?\DateTimeInterface $now = null): void
    {
        $now = CarbonImmutable::parse($now ?? now());

        DB::transaction(function () use ($productId, $now): void {
            Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();

            $rows = DealCampaignProduct::query()
                ->with('campaign')
                ->where('product_id', $productId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $windowEligible = [];
            foreach ($rows as $row) {
                $eligible = $row->is_active
                    && $row->campaign !== null
                    && $row->campaign->is_active
                    && $row->campaign->isWindowOpen($now);

                if ($eligible) {
                    $windowEligible[] = $row;
                } elseif ($row->active_product_guard !== null) {
                    $row->active_product_guard = null;
                    $row->save();
                }
            }

            if (count($windowEligible) > 1) {
                throw ValidationException::withMessages([
                    'products' => 'Overlapping active deal windows for the same product are not allowed.',
                ]);
            }

            foreach ($rows as $row) {
                $shouldGuard = count($windowEligible) === 1 && $windowEligible[0]->id === $row->id;
                $newGuard = $shouldGuard ? 1 : null;
                if ($row->active_product_guard !== $newGuard) {
                    $row->active_product_guard = $newGuard;
                    $row->save();
                }
            }
        });
    }

    /**
     * @param  array{product_id: int, deal_price_paise: int, is_active?: bool, display_order?: int}  $productRow
     */
    private function upsertCampaignProduct(User $actor, DealCampaign $campaign, array $productRow, int $index = 0): DealCampaignProduct
    {
        $product = Product::query()->whereKey((int) $productRow['product_id'])->lockForUpdate()->firstOrFail();
        $dealPrice = (int) $productRow['deal_price_paise'];
        $regular = (int) $product->selling_price_paise;
        $priceErrorKey = "products.{$index}.deal_price_paise";
        $productErrorKey = "products.{$index}.product_id";

        if ($dealPrice <= 0 || $dealPrice >= $regular) {
            throw ValidationException::withMessages([
                $priceErrorKey => "Deal price for {$product->name} must be positive and below the catalogue selling price.",
                'products' => "Deal price for product {$product->id} must be positive and below the catalogue selling price.",
            ]);
        }

        try {
            $this->assertNoScheduleOverlap(
                $product->id,
                $campaign->id,
                CarbonImmutable::parse($campaign->starts_at),
                CarbonImmutable::parse($campaign->ends_at),
                (bool) ($productRow['is_active'] ?? true) && $campaign->is_active,
            );
        } catch (ValidationException $e) {
            $messages = $e->errors();
            $messages[$productErrorKey] = $messages['products'] ?? ['Another active deal campaign already covers this product in an overlapping window.'];

            throw ValidationException::withMessages($messages);
        }

        $row = DealCampaignProduct::query()->firstOrNew([
            'deal_campaign_id' => $campaign->id,
            'product_id' => $product->id,
        ]);

        if (! $row->exists) {
            $row->created_by = $actor->id;
        }

        $row->fill([
            'regular_price_paise' => $regular,
            'deal_price_paise' => $dealPrice,
            'is_active' => (bool) ($productRow['is_active'] ?? true),
            'display_order' => (int) ($productRow['display_order'] ?? $index),
            'updated_by' => $actor->id,
        ]);
        $row->save();

        return $row;
    }

    private function deactivateProductRow(User $actor, DealCampaignProduct $row): void
    {
        $row->is_active = false;
        $row->active_product_guard = null;
        $row->updated_by = $actor->id;
        $row->save();
        $this->reconcileGuardsForProduct((int) $row->product_id);
    }

    private function assertWindow(CarbonImmutable $startsAt, CarbonImmutable $endsAt): void
    {
        if ($endsAt <= $startsAt) {
            throw ValidationException::withMessages([
                'ends_at' => 'Deal campaign end must be after start.',
            ]);
        }
    }

    private function assertNoScheduleOverlap(
        int $productId,
        int $campaignId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        bool $willParticipate,
    ): void {
        if (! $willParticipate) {
            return;
        }

        $conflicts = DealCampaignProduct::query()
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->where('deal_campaign_id', '!=', $campaignId)
            ->whereHas('campaign', function ($q) use ($startsAt, $endsAt): void {
                $q->where('is_active', true)
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt);
            })
            ->exists();

        if ($conflicts) {
            throw ValidationException::withMessages([
                'products' => 'Another active deal campaign already covers this product in an overlapping window.',
            ]);
        }
    }
}
