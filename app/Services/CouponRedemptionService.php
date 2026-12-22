<?php

namespace App\Services;

use App\Enums\CouponCooldownUnit;
use App\Enums\CouponRedemptionStatus;
use App\Models\Coupon;
use App\Models\CouponCustomerDailyRedemption;
use App\Models\CouponRedemption;
use App\Models\CustomerProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CouponRedemptionService
{
    public const PENDING_TTL_MINUTES = 30;

    public const LOCAL_TIMEZONE = 'Asia/Kolkata';

    public const VIOLATION_NOT_AVAILABLE = 'not_available';

    public const VIOLATION_COOLDOWN = 'cooldown';

    public const VIOLATION_GLOBAL_LIMIT = 'global_limit';

    public const VIOLATION_PER_CUSTOMER_LIMIT = 'per_customer_limit';

    public const VIOLATION_DAILY_LIMIT = 'daily_limit';

    private const MAX_DEADLOCK_RETRIES = 3;

    /**
     * @param  array{
     *     eligible_subtotal_paise: int,
     *     non_eligible_subtotal_paise: int,
     *     main_discount_paise: int,
     *     alternative_discount_paise: int,
     *     total_discount_paise: int
     * }  $moneySnapshot
     */
    public function reserve(
        Coupon $coupon,
        CustomerProfile $customer,
        string $idempotencyKey,
        array $moneySnapshot,
        ?int $orderId = null,
        ?\DateTimeInterface $now = null,
    ): CouponRedemption {
        $now = CarbonImmutable::parse($now ?? now())->timezone(config('app.timezone'));

        return $this->withDeadlockRetry(function () use ($coupon, $customer, $idempotencyKey, $moneySnapshot, $orderId, $now): CouponRedemption {
            return DB::transaction(function () use ($coupon, $customer, $idempotencyKey, $moneySnapshot, $orderId, $now): CouponRedemption {
                $existing = CouponRedemption::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }

                $lockedCoupon = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();

                $this->releaseExpiredPendingForCoupon($lockedCoupon, $now, customerProfileId: null);

                $availabilityViolation = $this->availabilityViolation($lockedCoupon, $customer, $now);
                if ($availabilityViolation !== null) {
                    throw ValidationException::withMessages(['coupon' => $availabilityViolation['message']]);
                }

                $bucketDate = $now->timezone(self::LOCAL_TIMEZONE)->toDateString();
                $dailyKey = [
                    'coupon_id' => $lockedCoupon->id,
                    'customer_profile_id' => $customer->id,
                    'bucket_date' => $bucketDate,
                ];

                $this->ensureAndLockDailyCounter($dailyKey, mode: 'create_ok');

                $this->assertCapacityAllows($lockedCoupon, $customer, $bucketDate);

                $redemption = CouponRedemption::query()->create([
                    'coupon_id' => $lockedCoupon->id,
                    'customer_profile_id' => $customer->id,
                    'order_id' => $orderId,
                    'idempotency_key' => $idempotencyKey,
                    'status' => CouponRedemptionStatus::Pending->value,
                    'eligible_subtotal_paise' => (int) $moneySnapshot['eligible_subtotal_paise'],
                    'non_eligible_subtotal_paise' => (int) $moneySnapshot['non_eligible_subtotal_paise'],
                    'main_discount_paise' => (int) $moneySnapshot['main_discount_paise'],
                    'alternative_discount_paise' => (int) $moneySnapshot['alternative_discount_paise'],
                    'total_discount_paise' => (int) $moneySnapshot['total_discount_paise'],
                    'bucket_date' => $bucketDate,
                    'reserved_at' => $now,
                    'expires_at' => $now->addMinutes(self::PENDING_TTL_MINUTES),
                ]);

                CouponCustomerDailyRedemption::query()
                    ->where($dailyKey)
                    ->update([
                        'pending_count' => DB::raw('pending_count + 1'),
                    ]);

                return $redemption;
            });
        });
    }

    public function redeem(CouponRedemption $redemption, ?\DateTimeInterface $now = null): CouponRedemption
    {
        $now = CarbonImmutable::parse($now ?? now());

        return $this->withDeadlockRetry(function () use ($redemption, $now): CouponRedemption {
            return DB::transaction(function () use ($redemption, $now): CouponRedemption {
                Coupon::query()->whereKey($redemption->coupon_id)->lockForUpdate()->firstOrFail();

                $locked = CouponRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === CouponRedemptionStatus::Redeemed) {
                    return $locked;
                }

                if ($locked->status !== CouponRedemptionStatus::Pending) {
                    throw ValidationException::withMessages([
                        'coupon' => 'Only pending coupon claims can be redeemed.',
                    ]);
                }

                $bucketDate = $locked->bucket_date instanceof \DateTimeInterface
                    ? CarbonImmutable::parse($locked->bucket_date)->toDateString()
                    : (string) $locked->bucket_date;

                $this->ensureAndLockDailyCounter([
                    'coupon_id' => $locked->coupon_id,
                    'customer_profile_id' => $locked->customer_profile_id,
                    'bucket_date' => $bucketDate,
                ], mode: 'must_exist');

                $updated = CouponRedemption::query()
                    ->whereKey($locked->id)
                    ->where('status', CouponRedemptionStatus::Pending->value)
                    ->update([
                        'status' => CouponRedemptionStatus::Redeemed->value,
                        'redeemed_at' => $now,
                    ]);

                if ($updated === 1) {
                    CouponCustomerDailyRedemption::query()
                        ->where('coupon_id', $locked->coupon_id)
                        ->where('customer_profile_id', $locked->customer_profile_id)
                        ->whereDate('bucket_date', $bucketDate)
                        ->update([
                            'pending_count' => DB::raw('GREATEST(pending_count - 1, 0)'),
                            'redeemed_count' => DB::raw('redeemed_count + 1'),
                        ]);
                }

                return $locked->fresh() ?? $locked;
            });
        });
    }

    public function release(
        CouponRedemption $redemption,
        string $reason = 'released',
        ?\DateTimeInterface $now = null,
    ): CouponRedemption {
        $now = CarbonImmutable::parse($now ?? now());

        return $this->withDeadlockRetry(function () use ($redemption, $reason, $now): CouponRedemption {
            return DB::transaction(function () use ($redemption, $reason, $now): CouponRedemption {
                Coupon::query()->whereKey($redemption->coupon_id)->lockForUpdate()->firstOrFail();

                $locked = CouponRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();

                return $this->releaseLockedPending($locked, $reason, $now);
            });
        });
    }

    public function restore(CouponRedemption $redemption, ?\DateTimeInterface $now = null): CouponRedemption
    {
        $now = CarbonImmutable::parse($now ?? now());

        return $this->withDeadlockRetry(function () use ($redemption, $now): CouponRedemption {
            return DB::transaction(function () use ($redemption, $now): CouponRedemption {
                Coupon::query()->whereKey($redemption->coupon_id)->lockForUpdate()->firstOrFail();

                $locked = CouponRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === CouponRedemptionStatus::Restored) {
                    return $locked;
                }

                if ($locked->status !== CouponRedemptionStatus::Redeemed) {
                    throw ValidationException::withMessages([
                        'coupon' => 'Only redeemed coupon claims can be restored.',
                    ]);
                }

                $bucketDate = $locked->bucket_date instanceof \DateTimeInterface
                    ? CarbonImmutable::parse($locked->bucket_date)->toDateString()
                    : (string) $locked->bucket_date;

                $this->ensureAndLockDailyCounter([
                    'coupon_id' => $locked->coupon_id,
                    'customer_profile_id' => $locked->customer_profile_id,
                    'bucket_date' => $bucketDate,
                ], mode: 'must_exist');

                $updated = CouponRedemption::query()
                    ->whereKey($locked->id)
                    ->where('status', CouponRedemptionStatus::Redeemed->value)
                    ->update([
                        'status' => CouponRedemptionStatus::Restored->value,
                        'restored_at' => $now,
                    ]);

                if ($updated === 1) {
                    CouponCustomerDailyRedemption::query()
                        ->where('coupon_id', $locked->coupon_id)
                        ->where('customer_profile_id', $locked->customer_profile_id)
                        ->whereDate('bucket_date', $bucketDate)
                        ->update([
                            'redeemed_count' => DB::raw('GREATEST(redeemed_count - 1, 0)'),
                        ]);
                }

                return $locked->fresh() ?? $locked;
            });
        });
    }

    /**
     * Sweeper backstop: release expired pendings coupon-by-coupon.
     */
    public function sweepExpired(?\DateTimeInterface $now = null): int
    {
        $now = CarbonImmutable::parse($now ?? now());
        $released = 0;

        $couponIds = CouponRedemption::query()
            ->where('status', CouponRedemptionStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->distinct()
            ->orderBy('coupon_id')
            ->pluck('coupon_id');

        foreach ($couponIds as $couponId) {
            $released += $this->withDeadlockRetry(function () use ($couponId, $now): int {
                return DB::transaction(function () use ($couponId, $now): int {
                    $coupon = Coupon::query()->whereKey($couponId)->lockForUpdate()->first();
                    if ($coupon === null) {
                        return 0;
                    }

                    return $this->releaseExpiredPendingForCoupon($coupon, $now, customerProfileId: null);
                });
            });
        }

        return $released;
    }

    public function isInCooldown(Coupon $coupon, CustomerProfile $customer, ?\DateTimeInterface $now = null): bool
    {
        if (! $coupon->cooldown_enabled) {
            return false;
        }

        $now = CarbonImmutable::parse($now ?? now());
        $anchor = CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->where('customer_profile_id', $customer->id)
            ->where('status', CouponRedemptionStatus::Redeemed->value)
            ->max('redeemed_at');

        if ($anchor === null) {
            return false;
        }

        $until = CarbonImmutable::parse($anchor);
        $value = (int) $coupon->cooldown_value;
        $unit = $coupon->cooldown_unit instanceof CouponCooldownUnit
            ? $coupon->cooldown_unit
            : CouponCooldownUnit::from((string) $coupon->cooldown_unit);

        $until = match ($unit) {
            CouponCooldownUnit::Minutes => $until->addMinutes($value),
            CouponCooldownUnit::Hours => $until->addHours($value),
        };

        return $now->lt($until);
    }

    /**
     * @return int Number of claims released
     */
    private function releaseExpiredPendingForCoupon(
        Coupon $coupon,
        CarbonImmutable $now,
        ?int $customerProfileId,
    ): int {
        $query = CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->where('status', CouponRedemptionStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->orderBy('id');

        if ($customerProfileId !== null) {
            $query->where('customer_profile_id', $customerProfileId);
        }

        $expired = $query->lockForUpdate()->get();
        if ($expired->isEmpty()) {
            return 0;
        }

        $keys = $expired
            ->map(function (CouponRedemption $row): array {
                $bucketDate = $row->bucket_date instanceof \DateTimeInterface
                    ? CarbonImmutable::parse($row->bucket_date)->toDateString()
                    : (string) $row->bucket_date;

                return [
                    'coupon_id' => (int) $row->coupon_id,
                    'customer_profile_id' => (int) $row->customer_profile_id,
                    'bucket_date' => $bucketDate,
                ];
            })
            ->unique(fn (array $key): string => $key['customer_profile_id'].'|'.$key['bucket_date'])
            ->sortBy([
                ['customer_profile_id', 'asc'],
                ['bucket_date', 'asc'],
            ])
            ->values();

        foreach ($keys as $key) {
            $this->ensureAndLockDailyCounter($key, mode: 'must_exist');
        }

        $released = 0;
        foreach ($expired as $row) {
            $before = $row->status;
            $result = $this->releaseLockedPending($row, 'expired', $now);
            if ($before === CouponRedemptionStatus::Pending && $result->status === CouponRedemptionStatus::Released) {
                $released++;
            }
        }

        return $released;
    }

    private function releaseLockedPending(
        CouponRedemption $locked,
        string $reason,
        CarbonImmutable $now,
    ): CouponRedemption {
        if ($locked->status === CouponRedemptionStatus::Released) {
            return $locked;
        }

        if ($locked->status !== CouponRedemptionStatus::Pending) {
            throw ValidationException::withMessages([
                'coupon' => 'Only pending coupon claims can be released.',
            ]);
        }

        $bucketDate = $locked->bucket_date instanceof \DateTimeInterface
            ? CarbonImmutable::parse($locked->bucket_date)->toDateString()
            : (string) $locked->bucket_date;

        $this->ensureAndLockDailyCounter([
            'coupon_id' => $locked->coupon_id,
            'customer_profile_id' => $locked->customer_profile_id,
            'bucket_date' => $bucketDate,
        ], mode: 'must_exist');

        $updated = CouponRedemption::query()
            ->whereKey($locked->id)
            ->where('status', CouponRedemptionStatus::Pending->value)
            ->update([
                'status' => CouponRedemptionStatus::Released->value,
                'released_at' => $now,
                'release_reason' => $reason,
            ]);

        if ($updated === 1) {
            CouponCustomerDailyRedemption::query()
                ->where('coupon_id', $locked->coupon_id)
                ->where('customer_profile_id', $locked->customer_profile_id)
                ->whereDate('bucket_date', $bucketDate)
                ->update([
                    'pending_count' => DB::raw('GREATEST(pending_count - 1, 0)'),
                ]);
        }

        return $locked->fresh() ?? $locked;
    }

    /**
     * @param  array{coupon_id: int, customer_profile_id: int, bucket_date: string}  $key
     */
    private function ensureAndLockDailyCounter(array $key, string $mode): CouponCustomerDailyRedemption
    {
        $row = CouponCustomerDailyRedemption::query()
            ->where('coupon_id', $key['coupon_id'])
            ->where('customer_profile_id', $key['customer_profile_id'])
            ->whereDate('bucket_date', $key['bucket_date'])
            ->lockForUpdate()
            ->first();

        if ($row !== null) {
            return $row;
        }

        if ($mode === 'must_exist') {
            throw new RuntimeException(
                "Missing coupon daily counter for coupon {$key['coupon_id']} customer {$key['customer_profile_id']} bucket {$key['bucket_date']}."
            );
        }

        try {
            CouponCustomerDailyRedemption::query()->create([
                'coupon_id' => $key['coupon_id'],
                'customer_profile_id' => $key['customer_profile_id'],
                'bucket_date' => $key['bucket_date'],
                'pending_count' => 0,
                'redeemed_count' => 0,
            ]);
        } catch (QueryException) {
            // Concurrent inserter won.
        }

        $row = CouponCustomerDailyRedemption::query()
            ->where('coupon_id', $key['coupon_id'])
            ->where('customer_profile_id', $key['customer_profile_id'])
            ->whereDate('bucket_date', $key['bucket_date'])
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            throw new RuntimeException('Retryable missing daily counter after insert.');
        }

        return $row;
    }

    /**
     * @throws ValidationException
     */
    private function assertCapacityAllows(Coupon $coupon, CustomerProfile $customer, string $bucketDate): void
    {
        $violation = $this->capacityViolation($coupon, $customer, $bucketDate);

        if ($violation !== null) {
            throw ValidationException::withMessages(['coupon' => $violation['message']]);
        }
    }

    /**
     * The single customer-level availability check used by reserve() (inside its locks) and by the
     * pre-payment coupon validation (read-only, no locks): active flag, validity window, cooldown,
     * global limit, per-customer limit and daily per-customer limit.
     *
     * @return array{code: string, message: string}|null null when the customer may use the coupon now
     */
    public function customerViolation(Coupon $coupon, CustomerProfile $customer, ?\DateTimeInterface $now = null): ?array
    {
        $now = CarbonImmutable::parse($now ?? now())->timezone(config('app.timezone'));

        return $this->availabilityViolation($coupon, $customer, $now)
            ?? $this->capacityViolation(
                $coupon,
                $customer,
                $now->timezone(self::LOCAL_TIMEZONE)->toDateString(),
                excludeExpiredPendingAt: $now,
            );
    }

    /**
     * Customer-facing result of customerViolation().
     *
     * @return array{ok: bool, code: ?string, label: ?string, message: ?string}
     */
    public function customerEligibility(Coupon $coupon, CustomerProfile $customer, ?\DateTimeInterface $now = null): array
    {
        $violation = $this->customerViolation($coupon, $customer, $now);

        if ($violation === null) {
            return ['ok' => true, 'code' => null, 'label' => null, 'message' => null];
        }

        $code = (string) $coupon->code;

        return match ($violation['code']) {
            self::VIOLATION_PER_CUSTOMER_LIMIT => [
                'ok' => false,
                'code' => $violation['code'],
                'label' => 'Already used',
                'message' => 'Coupon '.$code.' was already used the maximum number of times.',
            ],
            self::VIOLATION_DAILY_LIMIT => [
                'ok' => false,
                'code' => $violation['code'],
                'label' => 'Already used',
                'message' => 'Coupon '.$code.' was already used the maximum number of times today.',
            ],
            self::VIOLATION_COOLDOWN => [
                'ok' => false,
                'code' => $violation['code'],
                'label' => 'Already used',
                'message' => 'Coupon '.$code.' was used recently and is not available again yet.',
            ],
            self::VIOLATION_GLOBAL_LIMIT => [
                'ok' => false,
                'code' => $violation['code'],
                'label' => 'Not eligible',
                'message' => 'Coupon '.$code.' has been fully redeemed.',
            ],
            default => [
                'ok' => false,
                'code' => $violation['code'],
                'label' => 'Not eligible',
                'message' => 'Coupon '.$code.' is not available right now.',
            ],
        };
    }

    /**
     * @return array{code: string, message: string}|null
     */
    private function availabilityViolation(Coupon $coupon, CustomerProfile $customer, CarbonImmutable $now): ?array
    {
        if (! $coupon->is_active || ! $coupon->isWindowOpen($now)) {
            return ['code' => self::VIOLATION_NOT_AVAILABLE, 'message' => 'Coupon is not currently available.'];
        }

        if ($this->isInCooldown($coupon, $customer, $now)) {
            return ['code' => self::VIOLATION_COOLDOWN, 'message' => 'Coupon is in cooldown for this customer.'];
        }

        return null;
    }

    /**
     * @param  CarbonImmutable|null  $excludeExpiredPendingAt  read-only callers pass "now" so pending claims that
     *                                                         reserve() would release first are not counted
     * @return array{code: string, message: string}|null
     */
    private function capacityViolation(
        Coupon $coupon,
        CustomerProfile $customer,
        string $bucketDate,
        ?CarbonImmutable $excludeExpiredPendingAt = null,
    ): ?array {
        $countedClaims = function ($query) use ($excludeExpiredPendingAt) {
            $query->where(function ($inner) use ($excludeExpiredPendingAt): void {
                $inner->where('status', CouponRedemptionStatus::Redeemed->value)
                    ->orWhere(function ($pending) use ($excludeExpiredPendingAt): void {
                        $pending->where('status', CouponRedemptionStatus::Pending->value);

                        if ($excludeExpiredPendingAt !== null) {
                            $pending->where(function ($live) use ($excludeExpiredPendingAt): void {
                                $live->whereNull('expires_at')->orWhere('expires_at', '>', $excludeExpiredPendingAt);
                            });
                        }
                    });
            });
        };

        if ($coupon->global_redemption_limit !== null) {
            $globalUsed = CouponRedemption::query()
                ->where('coupon_id', $coupon->id)
                ->where($countedClaims)
                ->count();

            if ($globalUsed >= (int) $coupon->global_redemption_limit) {
                return ['code' => self::VIOLATION_GLOBAL_LIMIT, 'message' => 'Coupon global redemption limit reached.'];
            }
        }

        if ($coupon->per_customer_limit !== null) {
            $customerUsed = CouponRedemption::query()
                ->where('coupon_id', $coupon->id)
                ->where('customer_profile_id', $customer->id)
                ->where($countedClaims)
                ->count();

            if ($customerUsed >= (int) $coupon->per_customer_limit) {
                return ['code' => self::VIOLATION_PER_CUSTOMER_LIMIT, 'message' => 'Coupon per-customer limit reached.'];
            }
        }

        if ($coupon->daily_per_customer_limit !== null) {
            $daily = CouponCustomerDailyRedemption::query()
                ->where('coupon_id', $coupon->id)
                ->where('customer_profile_id', $customer->id)
                ->whereDate('bucket_date', $bucketDate)
                ->first();

            $used = ((int) ($daily?->pending_count ?? 0)) + ((int) ($daily?->redeemed_count ?? 0));

            if ($excludeExpiredPendingAt !== null && $used > 0) {
                $used -= CouponRedemption::query()
                    ->where('coupon_id', $coupon->id)
                    ->where('customer_profile_id', $customer->id)
                    ->whereDate('bucket_date', $bucketDate)
                    ->where('status', CouponRedemptionStatus::Pending->value)
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $excludeExpiredPendingAt)
                    ->count();
            }

            if (max(0, $used) >= (int) $coupon->daily_per_customer_limit) {
                return ['code' => self::VIOLATION_DAILY_LIMIT, 'message' => 'Coupon daily per-customer limit reached.'];
            }
        }

        return null;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withDeadlockRetry(callable $callback): mixed
    {
        $attempt = 0;

        beginning:
        $attempt++;
        try {
            return $callback();
        } catch (QueryException|RuntimeException $e) {
            $message = $e->getMessage();
            $retryable = str_contains($message, 'Deadlock')
                || str_contains($message, 'Retryable missing daily counter');

            if ($retryable && $attempt < self::MAX_DEADLOCK_RETRIES) {
                usleep(25_000 * $attempt);
                goto beginning;
            }

            throw $e;
        }
    }
}
