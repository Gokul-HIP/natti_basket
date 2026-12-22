<?php

namespace App\Services;

use App\Enums\CouponApplicationMode;
use App\Models\Coupon;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Collection;

class CartPricingService
{
    public function __construct(
        private readonly DealCampaignService $dealCampaignService,
        private readonly PromotionSelectionService $promotionSelectionService,
    ) {}

    /**
     * Price cart lines with deals, then select at most one coupon.
     *
     * @param  list<array{product_id: int, qty_milli: int}>  $items
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     subtotal_paise: int,
     *     deal_discount_paise: int,
     *     coupon: ?Coupon,
     *     coupon_calculation: ?array<string, mixed>,
     *     main_coupon_discount_paise: int,
     *     alternative_coupon_discount_paise: int,
     *     coupon_discount_paise: int,
     *     discount_paise: int,
     *     promotion_snapshot: array<string, mixed>
     * }
     */
    public function priceCart(array $items, ?string $enteredCouponCode = null, ?\DateTimeInterface $now = null): array
    {
        $now = $now ?? now();
        $productIds = array_values(array_unique(array_map(
            fn (array $item): int => (int) $item['product_id'],
            $items,
        )));

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->with('category')
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $lines = [];
        $calcLines = [];
        $subtotal = 0;
        $dealDiscount = 0;

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $qtyMilli = (int) $item['qty_milli'];
            $product = $products->get($productId);
            if ($product === null || $qtyMilli <= 0) {
                continue;
            }

            $regularUnit = (int) $product->selling_price_paise;
            $regularSubtotal = Money::lineSubtotalPaise($qtyMilli, $regularUnit);

            $dealRow = $this->dealCampaignService->resolveLiveDealForProduct($product, $now);
            $dealUnit = null;
            $lineDealDiscount = 0;
            $isDeal = false;

            if ($dealRow !== null) {
                $dealUnit = (int) $dealRow->deal_price_paise;
                $dealSubtotal = Money::lineSubtotalPaise($qtyMilli, $dealUnit);
                $lineDealDiscount = max(0, $regularSubtotal - $dealSubtotal);
                $isDeal = true;
            }

            $lines[] = [
                'product_id' => $productId,
                'category_id' => (int) $product->category_id,
                'qty_milli' => $qtyMilli,
                'regular_unit_price_paise' => $regularUnit,
                'deal_unit_price_paise' => $dealUnit,
                'deal_campaign_product_id' => $dealRow?->id,
                'regular_line_subtotal_paise' => $regularSubtotal,
                'deal_discount_paise' => $lineDealDiscount,
                'is_deal' => $isDeal,
            ];

            $calcLines[] = [
                'product_id' => $productId,
                'category_id' => (int) $product->category_id,
                'regular_line_subtotal_paise' => $regularSubtotal,
                'is_deal' => $isDeal,
            ];

            $subtotal += $regularSubtotal;
            $dealDiscount += $lineDealDiscount;
        }

        $enteredManual = null;
        if ($enteredCouponCode !== null && trim($enteredCouponCode) !== '') {
            $enteredManual = Coupon::query()
                ->with(['products', 'categories'])
                ->where('application_mode', CouponApplicationMode::Manual->value)
                ->where('code', strtoupper(trim($enteredCouponCode)))
                ->first();
        }

        $automatic = Coupon::query()
            ->with(['products', 'categories'])
            ->where('application_mode', CouponApplicationMode::Automatic->value)
            ->where('is_active', true)
            ->get();

        $selection = $this->promotionSelectionService->selectWinner($calcLines, $enteredManual, $automatic);
        $winner = $selection['winner'];
        $calculation = $selection['calculation'];

        $mainDiscount = (int) ($calculation['main_discount_paise'] ?? 0);
        $altDiscount = (int) ($calculation['alternative_discount_paise'] ?? 0);

        if ($winner !== null && $calculation !== null) {
            $mainAlloc = $calculation['main_allocations'] ?? [];
            $altAlloc = $calculation['alternative_allocations'] ?? [];
            foreach ($lines as $index => $line) {
                $pid = $line['product_id'];
                $lines[$index]['main_coupon_discount_paise'] = (int) ($mainAlloc[$pid] ?? 0);
                $lines[$index]['alternative_coupon_discount_paise'] = (int) ($altAlloc[$pid] ?? 0);
                $lines[$index]['net_line_paise'] = $line['regular_line_subtotal_paise']
                    - $line['deal_discount_paise']
                    - $lines[$index]['main_coupon_discount_paise']
                    - $lines[$index]['alternative_coupon_discount_paise'];
            }
        } else {
            foreach ($lines as $index => $line) {
                $lines[$index]['main_coupon_discount_paise'] = 0;
                $lines[$index]['alternative_coupon_discount_paise'] = 0;
                $lines[$index]['net_line_paise'] = $line['regular_line_subtotal_paise'] - $line['deal_discount_paise'];
            }
        }

        return [
            'lines' => $lines,
            'subtotal_paise' => $subtotal,
            'deal_discount_paise' => $dealDiscount,
            'coupon' => $winner,
            'coupon_calculation' => $calculation,
            'main_coupon_discount_paise' => $mainDiscount,
            'alternative_coupon_discount_paise' => $altDiscount,
            'coupon_discount_paise' => $mainDiscount + $altDiscount,
            'discount_paise' => $dealDiscount + $mainDiscount + $altDiscount,
            'promotion_snapshot' => [
                'entered_coupon_code' => $enteredCouponCode,
                'selection' => $selection['explanation'],
                'candidates' => $selection['candidates'],
            ],
        ];
    }

    /**
     * Select at most one coupon against caller-prepared merchandise lines.
     *
     * Used by storefront package carts where line money already reflects package selling prices.
     *
     * @param  list<array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal?: bool}>  $calcLines
     * @return array{
     *     coupon: ?Coupon,
     *     coupon_calculation: ?array<string, mixed>,
     *     main_coupon_discount_paise: int,
     *     alternative_coupon_discount_paise: int,
     *     coupon_discount_paise: int,
     *     promotion_snapshot: array<string, mixed>,
     *     selection_explanation: mixed
     * }
     */
    /**
     * @param  list<array{product_id: int, category_id?: int, regular_line_subtotal_paise: int, is_deal?: bool}>  $calcLines
     * @return array{
     *     coupon: ?Coupon,
     *     coupon_calculation: ?array<string, mixed>,
     *     main_coupon_discount_paise: int,
     *     alternative_coupon_discount_paise: int,
     *     coupon_discount_paise: int,
     *     promotion_snapshot: array<string, mixed>,
     *     selection_explanation: mixed,
     *     candidates: list<array{coupon_id: int, benefit_paise: int, passes_coupon_mov: bool}>
     * }
     */
    public function selectCouponForPreparedLines(
        array $calcLines,
        ?string $enteredCouponCode = null,
        bool $includeAutomaticCandidates = true,
        ?\Closure $customerEligibility = null,
    ): array {
        $normalized = $this->normalizePreparedLines($calcLines);

        $enteredPreferred = null;
        if ($enteredCouponCode !== null && trim($enteredCouponCode) !== '') {
            // Prefer the explicitly selected code (manual or automatic) for tie-breaks.
            $enteredPreferred = Coupon::query()
                ->with(['products', 'categories'])
                ->where('code', strtoupper(trim($enteredCouponCode)))
                ->first();
        }

        $automatic = $includeAutomaticCandidates
            ? Coupon::query()
                ->with(['products', 'categories'])
                ->where('application_mode', CouponApplicationMode::Automatic->value)
                ->where('is_active', true)
                ->get()
            : collect();

        $selection = $this->promotionSelectionService->selectWinner($normalized, $enteredPreferred, $automatic, $customerEligibility);
        $calculation = $selection['calculation'];
        $mainDiscount = (int) ($calculation['main_discount_paise'] ?? 0);
        $altDiscount = (int) ($calculation['alternative_discount_paise'] ?? 0);

        return [
            'coupon' => $selection['winner'],
            'coupon_calculation' => $calculation,
            'main_coupon_discount_paise' => $mainDiscount,
            'alternative_coupon_discount_paise' => $altDiscount,
            'coupon_discount_paise' => $mainDiscount + $altDiscount,
            'promotion_snapshot' => [
                'entered_coupon_code' => $enteredCouponCode,
                'selection' => $selection['explanation'],
                'candidates' => $selection['candidates'],
                'channel' => 'storefront',
                'include_automatic_candidates' => $includeAutomaticCandidates,
                'applied_rate_mode' => $calculation['applied_rate_mode'] ?? null,
                'applied_rate_bps' => $calculation['applied_rate_bps'] ?? null,
                'normal_rate_bps' => $calculation['normal_rate_bps'] ?? null,
                'alternate_rate_bps' => $calculation['alternate_rate_bps'] ?? null,
                'is_mixed_cart' => (bool) ($calculation['is_mixed_cart'] ?? false),
                'eligible_subtotal_paise' => (int) ($calculation['eligible_subtotal_paise'] ?? 0),
                'alternate_base_paise' => (int) ($calculation['alternate_base_paise'] ?? 0),
                'main_discount_paise' => $mainDiscount,
                'alternative_discount_paise' => $altDiscount,
                'coupon_discount_paise' => $mainDiscount + $altDiscount,
            ],
            'selection_explanation' => $selection['explanation'],
            'candidates' => $selection['candidates'],
        ];
    }

    /**
     * Eligible automatic offers for storefront display (Phase 10 evaluation, no auto-apply).
     *
     * @param  list<array{product_id: int, category_id?: int, regular_line_subtotal_paise: int, is_deal?: bool}>  $calcLines
     * @return list<array{coupon: Coupon, benefit_paise: int}>
     */
    public function eligibleAutomaticOffersForPreparedLines(array $calcLines): array
    {
        $normalized = $this->normalizePreparedLines($calcLines);
        $automatic = Coupon::query()
            ->with(['products', 'categories'])
            ->where('application_mode', CouponApplicationMode::Automatic->value)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $selection = $this->promotionSelectionService->selectWinner($normalized, null, $automatic);
        $benefitById = [];
        foreach ($selection['candidates'] as $candidate) {
            if ((int) $candidate['benefit_paise'] > 0 && (bool) $candidate['passes_coupon_mov']) {
                $benefitById[(int) $candidate['coupon_id']] = (int) $candidate['benefit_paise'];
            }
        }

        $offers = [];
        foreach ($automatic as $coupon) {
            $benefit = $benefitById[(int) $coupon->id] ?? 0;
            if ($benefit <= 0) {
                continue;
            }
            $offers[] = [
                'coupon' => $coupon,
                'benefit_paise' => $benefit,
            ];
        }

        usort($offers, static function (array $a, array $b): int {
            $benefitCmp = $b['benefit_paise'] <=> $a['benefit_paise'];
            if ($benefitCmp !== 0) {
                return $benefitCmp;
            }

            $priorityCmp = (int) $a['coupon']->priority <=> (int) $b['coupon']->priority;
            if ($priorityCmp !== 0) {
                return $priorityCmp;
            }

            return (int) $a['coupon']->id <=> (int) $b['coupon']->id;
        });

        return $offers;
    }

    /**
     * @param  list<array{product_id: int, category_id?: int, regular_line_subtotal_paise: int, is_deal?: bool}>  $calcLines
     * @return list<array{product_id: int, category_id: int, regular_line_subtotal_paise: int, is_deal: bool}>
     */
    private function normalizePreparedLines(array $calcLines): array
    {
        $normalized = [];
        foreach ($calcLines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $subtotal = (int) ($line['regular_line_subtotal_paise'] ?? 0);
            if ($productId <= 0 || $subtotal <= 0) {
                continue;
            }

            $normalized[] = [
                'product_id' => $productId,
                'category_id' => (int) ($line['category_id'] ?? 0),
                'regular_line_subtotal_paise' => $subtotal,
                'is_deal' => (bool) ($line['is_deal'] ?? false),
            ];
        }

        return $normalized;
    }
}
