<?php

namespace App\Services;

use App\Enums\CartGiftClaimStatus;
use App\Models\Cart;
use App\Models\CartGiftClaim;
use App\Models\CartGiftRule;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartGiftService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CartService $carts,
        private readonly StorefrontCatalogueService $catalogue,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     display_name?: ?string,
     *     threshold_paise: int,
     *     product_id: int,
     *     product_package_id: int,
     *     is_active?: bool,
     *     display_order?: int
     * }  $data
     */
    public function createRule(User $actor, array $data): CartGiftRule
    {
        return DB::transaction(function () use ($actor, $data): CartGiftRule {
            [$product, $package] = $this->assertGiftProductPackage(
                (int) $data['product_id'],
                (int) $data['product_package_id'],
            );
            $threshold = (int) $data['threshold_paise'];
            if ($threshold < 1) {
                throw ValidationException::withMessages([
                    'threshold_paise' => 'Threshold must be greater than zero.',
                ]);
            }

            $rule = CartGiftRule::query()->create([
                'name' => trim((string) $data['name']),
                'display_name' => filled($data['display_name'] ?? null) ? trim((string) $data['display_name']) : null,
                'threshold_paise' => $threshold,
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'display_order' => (int) ($data['display_order'] ?? 0),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log(
                action: 'cart_gift_rule.created',
                subject: $rule,
                targetLabel: $rule->name,
                newState: [
                    'threshold_paise' => $rule->threshold_paise,
                    'product_id' => $rule->product_id,
                    'product_package_id' => $rule->product_package_id,
                    'is_active' => $rule->is_active,
                ],
            );

            return $rule->load(['product', 'package']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRule(User $actor, CartGiftRule $rule, array $data): CartGiftRule
    {
        return DB::transaction(function () use ($actor, $rule, $data): CartGiftRule {
            $locked = CartGiftRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $productId = (int) ($data['product_id'] ?? $locked->product_id);
            $packageId = (int) ($data['product_package_id'] ?? $locked->product_package_id);
            [$product, $package] = $this->assertGiftProductPackage($productId, $packageId);

            $threshold = array_key_exists('threshold_paise', $data)
                ? (int) $data['threshold_paise']
                : (int) $locked->threshold_paise;
            if ($threshold < 1) {
                throw ValidationException::withMessages([
                    'threshold_paise' => 'Threshold must be greater than zero.',
                ]);
            }

            $previous = $locked->only([
                'name', 'display_name', 'threshold_paise', 'product_id', 'product_package_id', 'is_active', 'display_order',
            ]);

            $locked->fill([
                'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $locked->name,
                'display_name' => array_key_exists('display_name', $data)
                    ? (filled($data['display_name']) ? trim((string) $data['display_name']) : null)
                    : $locked->display_name,
                'threshold_paise' => $threshold,
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                'display_order' => array_key_exists('display_order', $data) ? (int) $data['display_order'] : $locked->display_order,
                'updated_by' => $actor->id,
            ])->save();

            $this->auditLogger->log(
                action: 'cart_gift_rule.updated',
                subject: $locked,
                targetLabel: $locked->name,
                previousState: $previous,
                newState: $locked->only([
                    'name', 'display_name', 'threshold_paise', 'product_id', 'product_package_id', 'is_active', 'display_order',
                ]),
            );

            return $locked->fresh(['product', 'package']) ?? $locked;
        });
    }

    public function deleteRule(User $actor, CartGiftRule $rule): void
    {
        DB::transaction(function () use ($rule): void {
            $locked = CartGiftRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            if ($locked->claims()->exists()) {
                throw ValidationException::withMessages([
                    'rule' => 'This gift rule has existing customer claims and cannot be deleted. Disable it instead.',
                ]);
            }

            $this->auditLogger->log(
                action: 'cart_gift_rule.deleted',
                subject: $locked,
                targetLabel: $locked->name,
                previousState: $locked->only([
                    'name', 'threshold_paise', 'product_id', 'product_package_id', 'is_active',
                ]),
            );

            $locked->delete();
        });
    }

    /**
     * @return Collection<int, CartGiftRule>
     */
    public function activeRules(): Collection
    {
        return CartGiftRule::query()
            ->where('is_active', true)
            ->with([
                'product' => static function ($query): void {
                    $query->with(['category:id,name,slug,is_active', 'primaryImage', 'storeInventories']);
                },
                'package',
            ])
            ->orderBy('threshold_paise')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Sync claim eligibility from purchasable subtotal, then present gift milestones.
     *
     * @return array{
     *     gifts: list<array<string, mixed>>,
     *     claims: list<array<string, mixed>>,
     *     progress_percent: float,
     *     next_threshold_paise: ?int,
     *     remaining_to_next_paise: int,
     *     unlocked_count: int,
     *     has_ineligible_claims: bool,
     *     message: string
     * }
     */
    public function presentForUser(User $user, int $purchasableSubtotalPaise): array
    {
        $cart = $this->carts->getOrCreateCart($user);
        $this->syncClaimEligibility($cart, $purchasableSubtotalPaise);

        $rules = $this->activeRules();
        $claims = CartGiftClaim::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->with(['rule', 'product.primaryImage', 'package'])
            ->get()
            ->keyBy('cart_gift_rule_id');

        $gifts = [];
        $unlockedCount = 0;
        foreach ($rules as $rule) {
            $claim = $claims->get($rule->id);
            $unlocked = $purchasableSubtotalPaise >= (int) $rule->threshold_paise;
            if ($unlocked) {
                $unlockedCount++;
            }

            $giftAvailable = $this->isGiftStockAvailable($rule);
            $state = 'locked';
            if ($claim !== null) {
                $state = $claim->status === CartGiftClaimStatus::Claimed ? 'claimed' : 'ineligible';
            } elseif ($unlocked && $giftAvailable) {
                $state = 'unlocked';
            } elseif ($unlocked && ! $giftAvailable) {
                $state = 'unavailable';
            }

            $gifts[] = $this->presentGiftCard($rule, $claim, $state, $purchasableSubtotalPaise, $giftAvailable);
        }

        $thresholds = $rules->pluck('threshold_paise')->map(fn ($v): int => (int) $v)->values()->all();
        $next = collect($thresholds)->first(fn (int $t): bool => $purchasableSubtotalPaise < $t);
        $progress = $this->progressPercent($purchasableSubtotalPaise, $thresholds);

        $claimRows = $claims->values()->map(fn (CartGiftClaim $claim): array => $this->presentClaim($claim))->all();
        $hasIneligible = collect($claimRows)->contains(fn (array $row): bool => $row['status'] === CartGiftClaimStatus::Ineligible->value);

        $message = 'Add fresh native veggies to your basket and unlock authentic farm rewards!';
        if ($next !== null) {
            $remaining = max(0, $next - $purchasableSubtotalPaise);
            $message = ($unlockedCount > 0 ? "You unlocked Gift #{$unlockedCount}! " : '')
                .'Add ₹'.number_format($remaining / 100, 0).' more for the next gift.';
        } elseif ($thresholds !== []) {
            $message = 'You unlocked every gift!';
        }

        return [
            'gifts' => $gifts,
            'claims' => $claimRows,
            'progress_percent' => $progress,
            'next_threshold_paise' => $next,
            'remaining_to_next_paise' => $next !== null ? max(0, $next - $purchasableSubtotalPaise) : 0,
            'unlocked_count' => $unlockedCount,
            'has_ineligible_claims' => $hasIneligible,
            'message' => $message,
        ];
    }

    public function claim(User $user, int $ruleId): CartGiftClaim
    {
        return DB::transaction(function () use ($user, $ruleId): CartGiftClaim {
            $cart = $this->carts->getOrCreateCart($user);
            $cart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();

            $rule = CartGiftRule::query()
                ->whereKey($ruleId)
                ->where('is_active', true)
                ->with(['product.category', 'product.storeInventories', 'package'])
                ->lockForUpdate()
                ->first();

            if ($rule === null) {
                throw ValidationException::withMessages([
                    'gift' => 'This free gift is no longer available.',
                ]);
            }

            $this->assertGiftProductPackage((int) $rule->product_id, (int) $rule->product_package_id);
            if (! $this->isGiftStockAvailable($rule)) {
                throw ValidationException::withMessages([
                    'gift' => 'This free gift is currently out of stock.',
                ]);
            }

            $summary = $this->carts->summarizeForUser($user);
            $subtotal = (int) $summary['purchasable_subtotal_paise'];
            if ($subtotal < (int) $rule->threshold_paise) {
                throw ValidationException::withMessages([
                    'gift' => 'Your basket has not reached this gift threshold yet.',
                ]);
            }

            $existing = CartGiftClaim::query()
                ->where('cart_id', $cart->id)
                ->where('cart_gift_rule_id', $rule->id)
                ->whereNull('committed_order_id')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->status === CartGiftClaimStatus::Claimed) {
                    throw ValidationException::withMessages([
                        'gift' => 'You have already claimed this gift.',
                    ]);
                }

                $existing->fill([
                    'product_id' => $rule->product_id,
                    'product_package_id' => $rule->product_package_id,
                    'threshold_paise_snapshot' => $rule->threshold_paise,
                    'status' => CartGiftClaimStatus::Claimed,
                ])->save();

                return $existing->fresh(['rule', 'product.primaryImage', 'package']) ?? $existing;
            }

            return CartGiftClaim::query()->create([
                'cart_id' => $cart->id,
                'cart_gift_rule_id' => $rule->id,
                'product_id' => $rule->product_id,
                'product_package_id' => $rule->product_package_id,
                'threshold_paise_snapshot' => $rule->threshold_paise,
                'status' => CartGiftClaimStatus::Claimed,
            ])->load(['rule', 'product.primaryImage', 'package']);
        });
    }

    public function syncClaimEligibility(Cart $cart, int $purchasableSubtotalPaise): void
    {
        $claims = CartGiftClaim::query()
            ->where('cart_id', $cart->id)
            ->whereNull('committed_order_id')
            ->get();

        foreach ($claims as $claim) {
            $eligible = $purchasableSubtotalPaise >= (int) $claim->threshold_paise_snapshot;
            $next = $eligible ? CartGiftClaimStatus::Claimed : CartGiftClaimStatus::Ineligible;
            if ($claim->status !== $next) {
                $claim->status = $next;
                $claim->save();
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function claimsForAdmin(User $customerUser): array
    {
        $cart = Cart::query()->where('user_id', $customerUser->id)->first();
        if ($cart === null) {
            return [];
        }

        $summary = $this->carts->summarizeForUser($customerUser);
        $this->syncClaimEligibility($cart, (int) $summary['purchasable_subtotal_paise']);

        return CartGiftClaim::query()
            ->where('cart_id', $cart->id)
            ->with(['rule', 'product.primaryImage', 'product.category', 'package'])
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (CartGiftClaim $claim): array => $this->presentClaim($claim))
            ->all();
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function assertGiftProductPackage(int $productId, int $packageId): array
    {
        $product = Product::query()
            ->publishable()
            ->with(['packages', 'storeInventories', 'category'])
            ->whereKey($productId)
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => 'Select a published product for the free gift.',
            ]);
        }

        $package = ProductPackage::query()
            ->whereKey($packageId)
            ->where('product_id', $product->id)
            ->first();

        if ($package === null) {
            throw ValidationException::withMessages([
                'product_package_id' => 'The selected package does not belong to this product.',
            ]);
        }

        return [$product, $package];
    }

    private function isGiftStockAvailable(CartGiftRule $rule): bool
    {
        $product = $rule->product;
        $package = $rule->package;
        if ($product === null || $package === null) {
            return false;
        }

        if (! $product->is_active || ! ($product->category?->is_active ?? false)) {
            if (! Product::query()->publishable()->whereKey($product->id)->exists()) {
                return false;
            }
        }

        return $this->carts->maxPurchasableUnitsFor($product, $package) >= 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentGiftCard(
        CartGiftRule $rule,
        ?CartGiftClaim $claim,
        string $state,
        int $subtotalPaise,
        bool $giftAvailable,
    ): array {
        $product = $rule->product;
        $package = $rule->package;
        $imagePath = $product?->primaryImage?->path;
        $mrpPaise = $package?->actual_price_paise;
        $sellingPaise = $package?->selling_price_paise;
        $remaining = max(0, (int) $rule->threshold_paise - $subtotalPaise);

        return [
            'rule_id' => $rule->id,
            'name' => $rule->customerFacingName(),
            'internal_name' => $rule->name,
            'description' => $product?->short_description
                ?: ($product?->description ? mb_substr(strip_tags((string) $product->description), 0, 120) : 'Farm reward unlocked by basket spend.'),
            'threshold_paise' => (int) $rule->threshold_paise,
            'threshold_rupees' => (int) round(((int) $rule->threshold_paise) / 100),
            'product_id' => $rule->product_id,
            'product_package_id' => $rule->product_package_id,
            'package_label' => $package?->label(),
            'image_url' => $this->catalogue->publicImageUrl($imagePath) ?? StorefrontCatalogueService::FALLBACK_IMAGE,
            'mrp_paise' => $mrpPaise !== null ? (int) $mrpPaise : null,
            'selling_price_paise' => $sellingPaise !== null ? (int) $sellingPaise : null,
            'customer_price_paise' => 0,
            'state' => $state,
            'unlocked' => in_array($state, ['unlocked', 'claimed', 'ineligible', 'unavailable'], true) && $subtotalPaise >= (int) $rule->threshold_paise,
            'claimed' => $claim !== null,
            'claim_status' => $claim?->status?->value,
            'can_claim' => $state === 'unlocked',
            'gift_available' => $giftAvailable,
            'remaining_paise' => $remaining,
            'step_label' => 'Gift',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentClaim(CartGiftClaim $claim): array
    {
        $product = $claim->product;
        $package = $claim->package;
        $rule = $claim->rule;
        $imagePath = $product?->primaryImage?->path;

        return [
            'id' => $claim->id,
            'cart_gift_rule_id' => $claim->cart_gift_rule_id,
            'status' => $claim->status->value,
            'status_label' => $claim->status->label(),
            'threshold_paise_snapshot' => (int) $claim->threshold_paise_snapshot,
            'threshold_rupees' => (int) round(((int) $claim->threshold_paise_snapshot) / 100),
            'rule_name' => $rule?->name,
            'display_name' => $rule?->customerFacingName() ?? ($product?->name ?? 'Free gift'),
            'product_name' => $product?->name ?? 'Unavailable product',
            'category' => $product?->category?->name,
            'package_label' => $package?->label() ?? 'Unavailable package',
            'quantity' => 1,
            'unit_price_paise' => 0,
            'line_total_paise' => 0,
            'image_url' => $this->catalogue->publicImageUrl($imagePath) ?? StorefrontCatalogueService::FALLBACK_IMAGE,
            'created_at_display' => $claim->created_at?->format('d M Y H:i'),
            'updated_at_display' => $claim->updated_at?->format('d M Y H:i'),
        ];
    }

    /**
     * @param  list<int>  $thresholds
     */
    private function progressPercent(int $subtotalPaise, array $thresholds): float
    {
        if ($thresholds === []) {
            return 0.0;
        }

        $sorted = collect($thresholds)->sort()->values()->all();
        if ($subtotalPaise <= $sorted[0]) {
            return $subtotalPaise <= 0 ? 0.0 : min(100.0, ($subtotalPaise / max(1, $sorted[0])) * (100 / max(1, count($sorted) - 1 || 1)));
        }

        if (count($sorted) === 1) {
            return $subtotalPaise >= $sorted[0] ? 100.0 : (($subtotalPaise / $sorted[0]) * 100.0);
        }

        $segment = 100 / (count($sorted) - 1);
        for ($index = 1; $index < count($sorted); $index++) {
            $start = $sorted[$index - 1];
            $end = $sorted[$index];
            if ($subtotalPaise < $end) {
                return $segment * ($index - 1) + (($subtotalPaise - $start) / max(1, $end - $start)) * $segment;
            }
        }

        return 100.0;
    }
}
