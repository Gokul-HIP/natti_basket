<?php

namespace App\Services;

use App\Enums\CouponApplicationMode;
use App\Enums\CouponCooldownUnit;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Models\Coupon;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CouponAdminService
{
    public const SETTING_KEY_AUTOMATIC_CODE_PREFIX = 'coupon.automatic_code_prefix';

    public const SETTING_KEY_RESERVED_AUTOMATIC_PREFIXES = 'coupon.automatic_code_reserved_prefixes';

    /**
     * Master switch for storefront coupon UX (manual entry + automatic offers).
     * Key retained for backward-compatible storage; meaning evolved from "manual entry only".
     */
    public const SETTING_KEY_ALLOW_MANUAL_ENTRY = 'coupon.allow_manual_entry';

    public const SETTING_KEY_STOREFRONT_COUPONS_ENABLED = self::SETTING_KEY_ALLOW_MANUAL_ENTRY;

    public const DEFAULT_AUTOMATIC_CODE_PREFIX = 'NB-FRESH-';

    public const DEFAULT_STOREFRONT_COUPONS_ENABLED = true;

    /** @deprecated Use DEFAULT_STOREFRONT_COUPONS_ENABLED */
    public const DEFAULT_ALLOW_MANUAL_ENTRY = self::DEFAULT_STOREFRONT_COUPONS_ENABLED;

    /**
     * Historically used automatic prefixes that stay reserved forever.
     *
     * @var list<string>
     */
    public const SEED_RESERVED_AUTOMATIC_PREFIXES = [
        'NB-AUTO-',
        'NB-FRESH-',
    ];

    private const CODE_SUFFIX_BYTES = 3;

    private const CODE_GENERATION_ATTEMPTS = 8;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function automaticCodePrefix(): string
    {
        $raw = SystemSetting::query()
            ->where('key', self::SETTING_KEY_AUTOMATIC_CODE_PREFIX)
            ->value('value');

        if (! is_string($raw) || $raw === '') {
            return self::DEFAULT_AUTOMATIC_CODE_PREFIX;
        }

        return $this->normalizePrefix($raw) ?? self::DEFAULT_AUTOMATIC_CODE_PREFIX;
    }

    /**
     * Whether the storefront Coupon section (manual + automatic offers) is enabled.
     */
    public function storefrontCouponsEnabled(): bool
    {
        $raw = SystemSetting::query()
            ->where('key', self::SETTING_KEY_STOREFRONT_COUPONS_ENABLED)
            ->value('value');

        if ($raw === null) {
            return self::DEFAULT_STOREFRONT_COUPONS_ENABLED;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @deprecated Use storefrontCouponsEnabled()
     */
    public function allowManualCouponEntry(): bool
    {
        return $this->storefrontCouponsEnabled();
    }

    public function updateStorefrontCouponsEnabled(User $actor, bool $enabled): bool
    {
        if (! $actor->can('coupons.manage')) {
            abort(403);
        }

        $previous = $this->storefrontCouponsEnabled();

        DB::transaction(function () use ($actor, $enabled): void {
            $row = SystemSetting::query()->firstOrNew(['key' => self::SETTING_KEY_STOREFRONT_COUPONS_ENABLED]);
            $row->value = $enabled ? '1' : '0';
            $row->updated_by = $actor->id;
            $row->save();
        }, 5);

        $this->auditLogger->log(
            action: 'coupons.storefront_enabled_setting_updated',
            subject: null,
            targetLabel: self::SETTING_KEY_STOREFRONT_COUPONS_ENABLED,
            previousState: ['storefront_coupons_enabled' => $previous],
            newState: ['storefront_coupons_enabled' => $enabled],
        );

        return $enabled;
    }

    /**
     * @deprecated Use updateStorefrontCouponsEnabled()
     */
    public function updateAllowManualCouponEntry(User $actor, bool $enabled): bool
    {
        return $this->updateStorefrontCouponsEnabled($actor, $enabled);
    }

    /**
     * @return list<string>
     */
    public function reservedAutomaticCodePrefixes(): array
    {
        $stored = $this->readReservedPrefixesFromStore();
        $merged = array_values(array_unique([
            ...self::SEED_RESERVED_AUTOMATIC_PREFIXES,
            ...$stored,
            $this->automaticCodePrefix(),
        ]));

        usort($merged, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $merged;
    }

    public function updateAutomaticCodePrefix(User $actor, string $prefix): string
    {
        if (! $actor->can('coupons.manage')) {
            abort(403);
        }

        $normalized = $this->normalizePrefix($prefix);
        if ($normalized === null) {
            throw ValidationException::withMessages([
                'automatic_coupon_prefix' => 'Automatic coupon prefix is required.',
            ]);
        }

        $this->assertValidAutomaticPrefixFormat($normalized);

        $manualConflict = Coupon::query()
            ->where('application_mode', CouponApplicationMode::Manual->value)
            ->where('code', 'like', $normalized.'%')
            ->exists();

        if ($manualConflict) {
            throw ValidationException::withMessages([
                'automatic_coupon_prefix' => "Cannot use {$normalized}: an existing manual coupon code already starts with this prefix.",
            ]);
        }

        $previous = $this->automaticCodePrefix();

        if ($previous === $normalized) {
            return $normalized;
        }

        DB::transaction(function () use ($actor, $normalized, $previous): void {
            $row = SystemSetting::query()->firstOrNew(['key' => self::SETTING_KEY_AUTOMATIC_CODE_PREFIX]);
            $row->value = $normalized;
            $row->updated_by = $actor->id;
            $row->save();

            $reserved = array_values(array_unique([
                ...self::SEED_RESERVED_AUTOMATIC_PREFIXES,
                ...$this->readReservedPrefixesFromStore(),
                $previous,
                $normalized,
            ]));

            $history = SystemSetting::query()->firstOrNew(['key' => self::SETTING_KEY_RESERVED_AUTOMATIC_PREFIXES]);
            $history->value = json_encode($reserved, JSON_THROW_ON_ERROR);
            $history->updated_by = $actor->id;
            $history->save();
        }, 5);

        $setting = SystemSetting::query()
            ->where('key', self::SETTING_KEY_AUTOMATIC_CODE_PREFIX)
            ->first();

        $this->auditLogger->log(
            action: 'coupon.automatic_prefix_updated',
            subject: $setting,
            targetLabel: self::SETTING_KEY_AUTOMATIC_CODE_PREFIX,
            previousState: ['automatic_coupon_prefix' => $previous],
            newState: ['automatic_coupon_prefix' => $normalized],
        );

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Coupon
    {
        $isAutomatic = ($data['application_mode'] ?? null) === CouponApplicationMode::Automatic->value;
        $maxAttempts = $isAutomatic ? self::CODE_GENERATION_ATTEMPTS : 1;
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use ($actor, $data): Coupon {
                    $payload = $this->validatedPayload($data, null, $data);

                    $coupon = Coupon::query()->create([
                        ...$payload,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);

                    $this->syncEligibilities($coupon, $data);

                    $this->auditLogger->log(
                        action: 'coupon.created',
                        subject: $coupon,
                        targetLabel: $coupon->code ?? $coupon->title,
                        newState: [
                            'code' => $coupon->code,
                            'title' => $coupon->title,
                            'application_mode' => $coupon->application_mode?->value ?? $coupon->application_mode,
                        ],
                    );

                    return $coupon->fresh(['products', 'categories']) ?? $coupon;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= $maxAttempts) {
                    if (! $isAutomatic) {
                        throw ValidationException::withMessages([
                            'code' => 'Coupon code already exists.',
                        ]);
                    }

                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Coupon $coupon, array $data): Coupon
    {
        $modeValue = (string) ($data['application_mode'] ?? ($coupon->application_mode?->value ?? $coupon->application_mode));
        $mode = CouponApplicationMode::from($modeValue);
        $willGenerate = $mode === CouponApplicationMode::Automatic
            && ($this->applicationModeOf($coupon) === CouponApplicationMode::Manual
                || $this->normalizeCode($coupon->code) === null);
        $maxAttempts = $willGenerate ? self::CODE_GENERATION_ATTEMPTS : 1;
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use ($actor, $coupon, $data): Coupon {
                    $merged = array_merge($coupon->toArray(), $data);
                    $payload = $this->validatedPayload($merged, $coupon, $data);

                    $coupon->fill([
                        ...$payload,
                        'updated_by' => $actor->id,
                    ])->save();

                    if (array_key_exists('product_ids', $data) || array_key_exists('category_ids', $data)) {
                        $this->syncEligibilities($coupon, $data);
                    }

                    $this->auditLogger->log(
                        action: 'coupon.updated',
                        subject: $coupon,
                        targetLabel: $coupon->code ?? $coupon->title,
                        newState: [
                            'code' => $coupon->code,
                            'title' => $coupon->title,
                            'is_active' => $coupon->is_active,
                        ],
                    );

                    return $coupon->fresh(['products', 'categories']) ?? $coupon;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= $maxAttempts) {
                    if ($mode === CouponApplicationMode::Manual) {
                        throw ValidationException::withMessages([
                            'code' => 'Coupon code already exists.',
                        ]);
                    }

                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private function validatedPayload(array $data, ?Coupon $existing, array $request): array
    {
        $mode = CouponApplicationMode::from((string) ($data['application_mode'] ?? throw ValidationException::withMessages([
            'application_mode' => 'Application mode is required.',
        ])));
        $type = CouponDiscountType::from((string) ($data['discount_type'] ?? throw ValidationException::withMessages([
            'discount_type' => 'Discount type is required.',
        ])));
        $scope = CouponEligibilityScope::from((string) ($data['eligibility_scope'] ?? throw ValidationException::withMessages([
            'eligibility_scope' => 'Eligibility scope is required.',
        ])));

        $code = $this->resolveCode($data, $mode, $existing, $request);

        $discountValue = $data['discount_value_paise'] ?? null;
        $discountRate = $data['discount_rate_bps'] ?? null;

        if ($type === CouponDiscountType::Fixed) {
            if ($discountValue === null || (int) $discountValue <= 0) {
                throw ValidationException::withMessages([
                    'discount_value_paise' => 'Fixed coupons require a positive discount_value_paise.',
                ]);
            }
            $discountRate = null;
            $discountValue = (int) $discountValue;
        } else {
            if ($discountRate === null || (int) $discountRate < 1 || (int) $discountRate > 10_000) {
                throw ValidationException::withMessages([
                    'discount_rate_bps' => 'Percentage coupons require discount_rate_bps between 1 and 10000.',
                ]);
            }
            $discountValue = null;
            $discountRate = (int) $discountRate;
        }

        $altBps = $data['alternative_discount_bps'] ?? null;
        if ($altBps !== null && $altBps !== '') {
            $altBps = (int) $altBps;
            if ($altBps < 1 || $altBps > 10_000) {
                throw ValidationException::withMessages([
                    'alternative_discount_bps' => 'Alternate discount percentage must be between 0.01% and 100%.',
                ]);
            }

            if ($type === CouponDiscountType::Percentage && $discountRate !== null && $altBps > (int) $discountRate) {
                throw ValidationException::withMessages([
                    'alternative_discount_bps' => 'Alternate discount percentage cannot exceed the normal discount percentage.',
                ]);
            }
        } else {
            $altBps = null;
        }

        $startsAt = $data['starts_at'] ?? null;
        $endsAt = $data['ends_at'] ?? null;
        if ($startsAt !== null && $endsAt !== null && $endsAt <= $startsAt) {
            throw ValidationException::withMessages([
                'ends_at' => 'Coupon end must be after start.',
            ]);
        }

        $cooldownEnabled = (bool) ($data['cooldown_enabled'] ?? false);
        $cooldownValue = $data['cooldown_value'] ?? null;
        $cooldownUnit = $data['cooldown_unit'] ?? null;
        if ($cooldownEnabled) {
            if ($cooldownValue === null || (int) $cooldownValue <= 0) {
                throw ValidationException::withMessages([
                    'cooldown_value' => 'Cooldown requires a positive value.',
                ]);
            }
            if ($cooldownUnit === null) {
                throw ValidationException::withMessages([
                    'cooldown_unit' => 'Cooldown requires a unit.',
                ]);
            }
            $cooldownUnit = CouponCooldownUnit::from((string) $cooldownUnit)->value;
            $cooldownValue = (int) $cooldownValue;
        } else {
            $cooldownValue = null;
            $cooldownUnit = null;
        }

        return [
            'code' => $code,
            'title' => (string) $data['title'],
            'description' => $data['description'] ?? null,
            'application_mode' => $mode->value,
            'discount_type' => $type->value,
            'discount_value_paise' => $discountValue,
            'discount_rate_bps' => $discountRate,
            'max_discount_paise' => isset($data['max_discount_paise']) ? (int) $data['max_discount_paise'] : null,
            'alternative_discount_bps' => $altBps,
            'minimum_order_value_paise' => isset($data['minimum_order_value_paise']) ? (int) $data['minimum_order_value_paise'] : null,
            'eligibility_scope' => $scope->value,
            'global_redemption_limit' => isset($data['global_redemption_limit']) ? (int) $data['global_redemption_limit'] : null,
            'per_customer_limit' => isset($data['per_customer_limit']) ? (int) $data['per_customer_limit'] : null,
            'daily_per_customer_limit' => isset($data['daily_per_customer_limit']) ? (int) $data['daily_per_customer_limit'] : null,
            'cooldown_enabled' => $cooldownEnabled,
            'cooldown_value' => $cooldownValue,
            'cooldown_unit' => $cooldownUnit,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'priority' => (int) ($data['priority'] ?? 100),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $request
     */
    private function resolveCode(array $data, CouponApplicationMode $mode, ?Coupon $existing, array $request): string
    {
        $existingMode = $existing !== null ? $this->applicationModeOf($existing) : null;
        $existingCode = $this->normalizeCode($existing?->code);

        if ($mode === CouponApplicationMode::Automatic) {
            // Never trust client-supplied automatic codes.
            if ($existingMode === CouponApplicationMode::Manual) {
                return $this->generateUniqueAutomaticCode();
            }

            if ($existingCode !== null) {
                return $existingCode;
            }

            return $this->generateUniqueAutomaticCode();
        }

        // Manual mode: administrator-entered codes only.
        $codeProvided = array_key_exists('code', $request);
        $submitted = $codeProvided ? $this->normalizeCode($request['code']) : null;

        if ($existingMode === CouponApplicationMode::Automatic) {
            if ($submitted === null || $submitted === $existingCode) {
                throw ValidationException::withMessages([
                    'code' => 'Enter a new manual coupon code. Automatic codes cannot be reused as manual codes.',
                ]);
            }

            $this->assertManualCodeDoesNotUseReservedPrefix($submitted);
            $this->assertUniqueCode($submitted, $existing);

            return $submitted;
        }

        if (! $codeProvided && $existing !== null) {
            if ($existingCode === null) {
                throw ValidationException::withMessages([
                    'code' => 'Manual coupons require a unique code.',
                ]);
            }

            return $existingCode;
        }

        if ($submitted === null) {
            throw ValidationException::withMessages([
                'code' => 'Manual coupons require a unique code.',
            ]);
        }

        $this->assertManualCodeDoesNotUseReservedPrefix($submitted);
        $this->assertUniqueCode($submitted, $existing);

        return $submitted;
    }

    private function applicationModeOf(Coupon $coupon): CouponApplicationMode
    {
        if ($coupon->application_mode instanceof CouponApplicationMode) {
            return $coupon->application_mode;
        }

        return CouponApplicationMode::from((string) $coupon->application_mode);
    }

    private function normalizeCode(mixed $code): ?string
    {
        if (! is_string($code)) {
            return null;
        }

        $normalized = strtoupper(trim($code));

        return $normalized === '' ? null : $normalized;
    }

    private function assertUniqueCode(string $code, ?Coupon $existing): void
    {
        $duplicate = Coupon::query()
            ->where('code', $code)
            ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'code' => 'Coupon code already exists.',
            ]);
        }
    }

    private function generateUniqueAutomaticCode(): string
    {
        $prefix = $this->automaticCodePrefix();

        for ($attempt = 0; $attempt < self::CODE_GENERATION_ATTEMPTS; $attempt++) {
            $suffix = strtoupper(bin2hex(random_bytes(self::CODE_SUFFIX_BYTES)));
            $code = $prefix.$suffix;

            if (! Coupon::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw ValidationException::withMessages([
            'code' => 'Unable to generate a unique coupon code. Please try again.',
        ]);
    }

    private function normalizePrefix(mixed $prefix): ?string
    {
        if (! is_string($prefix)) {
            return null;
        }

        $normalized = strtoupper(trim($prefix));

        return $normalized === '' ? null : $normalized;
    }

    private function assertValidAutomaticPrefixFormat(string $prefix): void
    {
        $length = strlen($prefix);

        if ($length < 2 || $length > 12) {
            throw ValidationException::withMessages([
                'automatic_coupon_prefix' => 'Automatic coupon prefix must be 2 to 12 characters.',
            ]);
        }

        if (! preg_match('/^[A-Z0-9-]+$/', $prefix)) {
            throw ValidationException::withMessages([
                'automatic_coupon_prefix' => 'Automatic coupon prefix may only contain A-Z, 0-9, and hyphens.',
            ]);
        }

        if (! str_ends_with($prefix, '-')) {
            throw ValidationException::withMessages([
                'automatic_coupon_prefix' => 'Automatic coupon prefix must end with a hyphen.',
            ]);
        }
    }

    private function assertManualCodeDoesNotUseReservedPrefix(string $code): void
    {
        foreach ($this->reservedAutomaticCodePrefixes() as $prefix) {
            if (str_starts_with($code, $prefix)) {
                throw ValidationException::withMessages([
                    'code' => "Manual coupon codes cannot use the {$prefix} prefix.",
                ]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function readReservedPrefixesFromStore(): array
    {
        $raw = SystemSetting::query()
            ->where('key', self::SETTING_KEY_RESERVED_AUTOMATIC_PREFIXES)
            ->value('value');

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $prefixes = [];
        foreach ($decoded as $item) {
            $normalized = $this->normalizePrefix($item);
            if ($normalized !== null) {
                $prefixes[] = $normalized;
            }
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncEligibilities(Coupon $coupon, array $data): void
    {
        $scope = $coupon->eligibility_scope instanceof CouponEligibilityScope
            ? $coupon->eligibility_scope
            : CouponEligibilityScope::from((string) $coupon->eligibility_scope);

        $productIds = array_values(array_unique(array_map('intval', $data['product_ids'] ?? [])));
        $categoryIds = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));

        if (in_array($scope, [CouponEligibilityScope::SelectedProducts, CouponEligibilityScope::Combined], true) && $productIds === [] && $scope === CouponEligibilityScope::SelectedProducts) {
            throw ValidationException::withMessages([
                'product_ids' => 'Selected products scope requires at least one product.',
            ]);
        }

        if (in_array($scope, [CouponEligibilityScope::SelectedCategories, CouponEligibilityScope::Combined], true) && $categoryIds === [] && $scope === CouponEligibilityScope::SelectedCategories) {
            throw ValidationException::withMessages([
                'category_ids' => 'Selected categories scope requires at least one category.',
            ]);
        }

        if ($scope === CouponEligibilityScope::Combined && $productIds === [] && $categoryIds === []) {
            throw ValidationException::withMessages([
                'product_ids' => 'Combined scope requires at least one product or category.',
            ]);
        }

        if ($scope === CouponEligibilityScope::AllProducts) {
            $productIds = [];
            $categoryIds = [];
        }

        $coupon->products()->sync($productIds);
        $coupon->categories()->sync($categoryIds);
    }
}
