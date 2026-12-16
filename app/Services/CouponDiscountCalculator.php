<?php

namespace App\Services;

use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Models\Coupon;
use App\Support\Money;

class CouponDiscountCalculator
{
    public const RATE_MODE_NORMAL = 'normal';

    public const RATE_MODE_ALTERNATE = 'alternate';

    /**
     * @param  list<array{
     *     product_id: int,
     *     category_id: int,
     *     regular_line_subtotal_paise: int,
     *     is_deal: bool
     * }>  $lines
     * @return array{
     *     eligible_subtotal_paise: int,
     *     alternative_subtotal_paise: int,
     *     non_eligible_subtotal_paise: int,
     *     alternate_base_paise: int,
     *     main_discount_paise: int,
     *     alternative_discount_paise: int,
     *     total_discount_paise: int,
     *     main_allocations: array<int, int>,
     *     alternative_allocations: array<int, int>,
     *     passes_coupon_mov: bool,
     *     is_mixed_cart: bool,
     *     applied_rate_mode: ?string,
     *     applied_rate_bps: ?int,
     *     normal_rate_bps: ?int,
     *     alternate_rate_bps: ?int,
     *     discount_type: string
     * }
     */
    public function calculate(Coupon $coupon, array $lines): array
    {
        $eligibleProductIds = $coupon->relationLoaded('products')
            ? $coupon->products->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : $coupon->products()->pluck('products.id')->map(fn ($id): int => (int) $id)->all();

        $eligibleCategoryIds = $coupon->relationLoaded('categories')
            ? $coupon->categories->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : $coupon->categories()->pluck('categories.id')->map(fn ($id): int => (int) $id)->all();

        $mainPool = [];
        $altPool = [];
        $eligibleSubtotal = 0;
        $nonEligibleSubtotal = 0;

        foreach ($lines as $line) {
            if ($line['is_deal']) {
                continue;
            }

            $subtotal = max(0, (int) $line['regular_line_subtotal_paise']);
            if ($subtotal <= 0) {
                continue;
            }

            $inMain = $this->isInMainPool(
                $coupon->eligibility_scope,
                (int) $line['product_id'],
                (int) $line['category_id'],
                $eligibleProductIds,
                $eligibleCategoryIds,
            );

            if ($inMain) {
                $mainPool[] = $line;
                $eligibleSubtotal += $subtotal;
            } else {
                $altPool[] = $line;
                $nonEligibleSubtotal += $subtotal;
            }
        }

        $type = $coupon->discount_type instanceof CouponDiscountType
            ? $coupon->discount_type
            : CouponDiscountType::from((string) $coupon->discount_type);

        $normalRateBps = $type === CouponDiscountType::Percentage
            ? (int) ($coupon->discount_rate_bps ?? 0)
            : null;
        $alternateRateBps = $coupon->alternative_discount_bps !== null
            ? (int) $coupon->alternative_discount_bps
            : null;

        $isMixedCart = $eligibleSubtotal > 0 && $nonEligibleSubtotal > 0;
        $alternateBase = $eligibleSubtotal + $nonEligibleSubtotal;
        $passesMov = $coupon->minimum_order_value_paise === null
            || $eligibleSubtotal >= (int) $coupon->minimum_order_value_paise;

        $empty = [
            'eligible_subtotal_paise' => $eligibleSubtotal,
            'alternative_subtotal_paise' => $nonEligibleSubtotal,
            'non_eligible_subtotal_paise' => $nonEligibleSubtotal,
            'alternate_base_paise' => $alternateBase,
            'main_discount_paise' => 0,
            'alternative_discount_paise' => 0,
            'total_discount_paise' => 0,
            'main_allocations' => $this->zeroAllocations($mainPool),
            'alternative_allocations' => $this->zeroAllocations($altPool),
            'passes_coupon_mov' => $passesMov,
            'is_mixed_cart' => $isMixedCart,
            'applied_rate_mode' => null,
            'applied_rate_bps' => null,
            'normal_rate_bps' => $normalRateBps > 0 ? $normalRateBps : null,
            'alternate_rate_bps' => $alternateRateBps,
            'discount_type' => $type->value,
        ];

        if ($eligibleSubtotal <= 0 || ! $passesMov) {
            return $empty;
        }

        // Mixed cart + configured alternate rate → apply alternate % to the full merchandise base.
        if ($isMixedCart && $alternateRateBps !== null && $alternateRateBps > 0) {
            $face = Money::percentageOfPaise($alternateBase, $alternateRateBps);
            if ($coupon->max_discount_paise !== null) {
                $face = min($face, (int) $coupon->max_discount_paise);
            }
            $realizedAlt = min($face, $alternateBase);
            $combinedPool = array_merge($mainPool, $altPool);

            return [
                'eligible_subtotal_paise' => $eligibleSubtotal,
                'alternative_subtotal_paise' => $nonEligibleSubtotal,
                'non_eligible_subtotal_paise' => $nonEligibleSubtotal,
                'alternate_base_paise' => $alternateBase,
                'main_discount_paise' => 0,
                'alternative_discount_paise' => $realizedAlt,
                'total_discount_paise' => $realizedAlt,
                'main_allocations' => $this->zeroAllocations($mainPool),
                'alternative_allocations' => $this->allocateLargestRemainder($combinedPool, $realizedAlt),
                'passes_coupon_mov' => true,
                'is_mixed_cart' => true,
                'applied_rate_mode' => self::RATE_MODE_ALTERNATE,
                'applied_rate_bps' => $alternateRateBps,
                'normal_rate_bps' => $normalRateBps > 0 ? $normalRateBps : null,
                'alternate_rate_bps' => $alternateRateBps,
                'discount_type' => $type->value,
            ];
        }

        // Eligible-only, or mixed without an alternate rate → normal product-specific discount only.
        $mainFace = $this->mainFacePaise($coupon, $eligibleSubtotal);
        $realizedMain = min($mainFace, $eligibleSubtotal);

        return [
            'eligible_subtotal_paise' => $eligibleSubtotal,
            'alternative_subtotal_paise' => $nonEligibleSubtotal,
            'non_eligible_subtotal_paise' => $nonEligibleSubtotal,
            'alternate_base_paise' => $alternateBase,
            'main_discount_paise' => $realizedMain,
            'alternative_discount_paise' => 0,
            'total_discount_paise' => $realizedMain,
            'main_allocations' => $this->allocateLargestRemainder($mainPool, $realizedMain),
            'alternative_allocations' => $this->zeroAllocations($altPool),
            'passes_coupon_mov' => true,
            'is_mixed_cart' => $isMixedCart,
            'applied_rate_mode' => $realizedMain > 0 ? self::RATE_MODE_NORMAL : null,
            'applied_rate_bps' => $realizedMain > 0 && $normalRateBps !== null && $normalRateBps > 0
                ? $normalRateBps
                : null,
            'normal_rate_bps' => $normalRateBps > 0 ? $normalRateBps : null,
            'alternate_rate_bps' => $alternateRateBps,
            'discount_type' => $type->value,
        ];
    }

    /**
     * @param  list<int>  $eligibleProductIds
     * @param  list<int>  $eligibleCategoryIds
     */
    public function isInMainPool(
        CouponEligibilityScope|string $scope,
        int $productId,
        int $categoryId,
        array $eligibleProductIds,
        array $eligibleCategoryIds,
    ): bool {
        $scope = $scope instanceof CouponEligibilityScope
            ? $scope
            : CouponEligibilityScope::from($scope);

        return match ($scope) {
            CouponEligibilityScope::AllProducts => true,
            CouponEligibilityScope::SelectedProducts => in_array($productId, $eligibleProductIds, true),
            CouponEligibilityScope::SelectedCategories => in_array($categoryId, $eligibleCategoryIds, true),
            CouponEligibilityScope::Combined => in_array($productId, $eligibleProductIds, true)
                || in_array($categoryId, $eligibleCategoryIds, true),
        };
    }

    private function mainFacePaise(Coupon $coupon, int $eligibleSubtotal): int
    {
        $type = $coupon->discount_type instanceof CouponDiscountType
            ? $coupon->discount_type
            : CouponDiscountType::from((string) $coupon->discount_type);

        if ($type === CouponDiscountType::Fixed) {
            return max(0, (int) $coupon->discount_value_paise);
        }

        $face = Money::percentageOfPaise($eligibleSubtotal, (int) $coupon->discount_rate_bps);
        if ($coupon->max_discount_paise !== null) {
            $face = min($face, (int) $coupon->max_discount_paise);
        }

        return $face;
    }

    /**
     * @param  list<array{product_id: int, regular_line_subtotal_paise: int}>  $pool
     * @return array<int, int>
     */
    private function zeroAllocations(array $pool): array
    {
        $allocations = [];
        foreach ($pool as $line) {
            $allocations[(int) $line['product_id']] = 0;
        }

        return $allocations;
    }

    /**
     * Deterministic largest-remainder: higher line amount first, then lower product_id.
     *
     * @param  list<array{product_id: int, regular_line_subtotal_paise: int}>  $pool
     * @return array<int, int> product_id => allocated paise
     */
    private function allocateLargestRemainder(array $pool, int $amountPaise): array
    {
        $allocations = [];
        foreach ($pool as $line) {
            $allocations[(int) $line['product_id']] = 0;
        }

        if ($amountPaise <= 0 || $pool === []) {
            return $allocations;
        }

        $total = array_sum(array_map(
            fn (array $line): int => (int) $line['regular_line_subtotal_paise'],
            $pool,
        ));

        if ($total <= 0) {
            return $allocations;
        }

        $amountPaise = min($amountPaise, $total);

        usort($pool, function (array $a, array $b): int {
            $subCmp = (int) $b['regular_line_subtotal_paise'] <=> (int) $a['regular_line_subtotal_paise'];
            if ($subCmp !== 0) {
                return $subCmp;
            }

            return (int) $a['product_id'] <=> (int) $b['product_id'];
        });

        $assigned = 0;
        $remainders = [];

        foreach ($pool as $index => $line) {
            $productId = (int) $line['product_id'];
            $subtotal = (int) $line['regular_line_subtotal_paise'];
            $exact = ($amountPaise * $subtotal) / $total;
            $floor = (int) floor($exact);
            $allocations[$productId] = $floor;
            $assigned += $floor;
            $remainders[] = [
                'index' => $index,
                'product_id' => $productId,
                'fraction' => $exact - $floor,
                'subtotal' => $subtotal,
            ];
        }

        $leftover = $amountPaise - $assigned;
        usort($remainders, function (array $a, array $b): int {
            $fracCmp = $b['fraction'] <=> $a['fraction'];
            if ($fracCmp !== 0) {
                return $fracCmp;
            }

            $subCmp = $b['subtotal'] <=> $a['subtotal'];
            if ($subCmp !== 0) {
                return $subCmp;
            }

            return $a['product_id'] <=> $b['product_id'];
        });

        foreach ($remainders as $entry) {
            if ($leftover <= 0) {
                break;
            }
            $allocations[$entry['product_id']]++;
            $leftover--;
        }

        return $allocations;
    }
}
