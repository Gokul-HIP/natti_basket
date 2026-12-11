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
}
