<?php

namespace App\Console\Commands;

use App\Services\CouponRedemptionService;
use Illuminate\Console\Command;

class SweepExpiredCouponClaimsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'coupons:sweep-expired';

    /**
     * @var string
     */
    protected $description = 'Release expired pending coupon claims and free sticky daily-bucket capacity';

    public function handle(CouponRedemptionService $couponRedemptionService): int
    {
        $released = $couponRedemptionService->sweepExpired();

        $this->info("Released {$released} expired pending coupon claim(s).");

        return self::SUCCESS;
    }
}
