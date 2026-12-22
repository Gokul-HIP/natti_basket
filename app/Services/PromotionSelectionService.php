<?php

namespace App\Services;

use App\Enums\CouponApplicationMode;
use App\Models\Coupon;
use Illuminate\Support\Collection;

class PromotionSelectionService
{
    public function __construct(
        private readonly CouponDiscountCalculator $calculator,
    ) {}

    /**
     * Deterministic single-coupon winner selection (§5.3).
     *
     * @param  list<array{
     *     product_id: int,
     *     category_id: int,
     *     regular_line_subtotal_paise: int,
     *     is_deal: bool
     * }>  $lines
     * @param  Collection<int, Coupon>|list<Coupon>  $automaticCoupons
     * @param  (\Closure(Coupon): bool)|null  $customerEligibility
     * @return array{
     *     winner: ?Coupon,
     *     calculation: ?array<string, mixed>,
     *     candidates: list<array{coupon_id: int, benefit_paise: int, passes_coupon_mov: bool}>,
     *     explanation: array<string, mixed>
     * }
     */
    public function selectWinner(
        array $lines,
        ?Coupon $enteredManualCoupon,
        Collection|array $automaticCoupons,
        ?\Closure $customerEligibility = null,
    ): array {
        $automaticCoupons = Collection::wrap($automaticCoupons);

        $candidates = collect();
        if ($enteredManualCoupon !== null) {
            $candidates->push($enteredManualCoupon);
        }
        foreach ($automaticCoupons as $coupon) {
            $candidates->push($coupon);
        }

        $candidates = $candidates
            ->unique(fn (Coupon $c): int => $c->id)
            ->values();

        $evaluated = [];
        foreach ($candidates as $coupon) {
            if (! $coupon->is_active || ! $coupon->isWindowOpen()) {
                continue;
            }

            // Optional per-customer gate (usage limits, cooldown) so a coupon the customer can no longer use never wins.
            if ($customerEligibility !== null && ! $customerEligibility($coupon)) {
                continue;
            }

            $calc = $this->calculator->calculate($coupon, $lines);
            if (! $calc['passes_coupon_mov'] || $calc['total_discount_paise'] <= 0) {
                $evaluated[] = [
                    'coupon' => $coupon,
                    'benefit_paise' => 0,
                    'passes_coupon_mov' => $calc['passes_coupon_mov'],
                    'calculation' => $calc,
                    'eligible' => false,
                ];

                continue;
            }

            $evaluated[] = [
                'coupon' => $coupon,
                'benefit_paise' => $calc['total_discount_paise'],
                'passes_coupon_mov' => true,
                'calculation' => $calc,
                'eligible' => true,
            ];
        }

        $eligible = array_values(array_filter($evaluated, fn (array $row): bool => $row['eligible']));

        if ($eligible === []) {
            return [
                'winner' => null,
                'calculation' => null,
                'candidates' => array_map(fn (array $row): array => [
                    'coupon_id' => $row['coupon']->id,
                    'benefit_paise' => $row['benefit_paise'],
                    'passes_coupon_mov' => $row['passes_coupon_mov'],
                ], $evaluated),
                'explanation' => [
                    'reason' => 'no_eligible_coupon',
                    'entered_coupon_id' => $enteredManualCoupon?->id,
                ],
            ];
        }

        $maxBenefit = max(array_map(fn (array $row): int => $row['benefit_paise'], $eligible));
        $tied = array_values(array_filter(
            $eligible,
            fn (array $row): bool => $row['benefit_paise'] === $maxBenefit,
        ));

        $winnerRow = null;
        $tieBreak = 'sole_max';

        if (count($tied) === 1) {
            $winnerRow = $tied[0];
        } else {
            $manualInTie = null;
            if ($enteredManualCoupon !== null) {
                foreach ($tied as $row) {
                    if ($row['coupon']->id === $enteredManualCoupon->id) {
                        $manualInTie = $row;
                        break;
                    }
                }
            }

            if ($manualInTie !== null) {
                $winnerRow = $manualInTie;
                $tieBreak = 'manual_equal_benefit';
            } else {
                usort($tied, function (array $a, array $b): int {
                    $priorityCmp = (int) $a['coupon']->priority <=> (int) $b['coupon']->priority;
                    if ($priorityCmp !== 0) {
                        return $priorityCmp;
                    }

                    return (int) $a['coupon']->id <=> (int) $b['coupon']->id;
                });
                $winnerRow = $tied[0];
                $tieBreak = 'priority_then_id';
            }
        }

        /** @var Coupon $winner */
        $winner = $winnerRow['coupon'];

        return [
            'winner' => $winner,
            'calculation' => $winnerRow['calculation'],
            'candidates' => array_map(fn (array $row): array => [
                'coupon_id' => $row['coupon']->id,
                'benefit_paise' => $row['benefit_paise'],
                'passes_coupon_mov' => $row['passes_coupon_mov'],
            ], $evaluated),
            'explanation' => [
                'reason' => 'selected',
                'tie_break' => $tieBreak,
                'winner_coupon_id' => $winner->id,
                'winner_benefit_paise' => $winnerRow['benefit_paise'],
                'entered_coupon_id' => $enteredManualCoupon?->id,
                'winner_mode' => $winner->application_mode instanceof CouponApplicationMode
                    ? $winner->application_mode->value
                    : (string) $winner->application_mode,
            ],
        ];
    }
}
