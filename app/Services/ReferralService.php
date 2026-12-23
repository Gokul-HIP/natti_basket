<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\ReferralStatus;
use App\Enums\WalletTransactionSource;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\User;
use App\Services\Auth\MobileNumberNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Referral program: stable customer codes, attaching a code to a new customer, and paying (and taking back) the
 * rewards through the wallet. Rewards are paid once, when the referred customer's first order is delivered, using
 * the same hooks and idempotent wallet keys as cashback.
 *
 * Decisions: a referral still pays if the program is switched off after the code was attached (like cashback for
 * orders placed while it was on); a first delivered order below the minimum rejects the referral for good.
 */
class ReferralService
{
    public const CODE_PREFIX = 'NB-REF-';

    /** No 0, O, 1 or I so a code read aloud or typed from a screenshot is never ambiguous. */
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const CODE_PATTERN = '/^NB-REF-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{6}$/';

    public const SESSION_KEY = 'referral.code';

    public const COOKIE_NAME = 'nb_ref';

    public const COOKIE_MINUTES = 43200;

    public const LIST_LIMIT = 50;

    public function __construct(
        private readonly WalletService $wallets,
        private readonly OrderCashbackService $cashback,
        private readonly AuditLogger $auditLogger,
        private readonly MobileNumberNormalizer $mobiles,
    ) {}

    public static function creditKey(Referral $referral, string $side): string
    {
        return 'referral-'.$side.'-'.$referral->id;
    }

    public static function reversalKey(Referral $referral, string $side): string
    {
        return 'referral-reversal-'.$side.'-'.$referral->id;
    }

    /**
     * A random code string in the NB-REF-XXXXXX format. Uniqueness is the caller's job ({@see self::codeFor()}).
     */
    public static function generateCodeString(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $last = strlen($alphabet) - 1;
        $suffix = '';
        for ($i = 0; $i < 6; $i++) {
            $suffix .= $alphabet[random_int(0, $last)];
        }

        return self::CODE_PREFIX.$suffix;
    }

    public static function normalizeCode(?string $raw): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim((string) $raw)) ?? '');
    }

    public static function isWellFormed(?string $raw): bool
    {
        return preg_match(self::CODE_PATTERN, self::normalizeCode($raw)) === 1;
    }

    public static function formatRupees(int $paise): string
    {
        $rupees = $paise / 100;

        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
    }

    /**
     * First name only, used wherever another customer is mentioned.
     */
    public static function firstName(User $user): string
    {
        $first = trim((string) strtok(trim((string) $user->name), ' '));

        return $first !== '' ? $first : 'A friend';
    }

    /**
     * First name plus the last two digits of the mobile number: enough for the referrer to recognise a friend and
     * nothing that identifies them to a stranger.
     */
    public static function maskedName(?User $user): string
    {
        if ($user === null) {
            return 'A friend';
        }

        $digits = preg_replace('/\D+/', '', (string) $user->mobile_number) ?? '';

        return strlen($digits) >= 2
            ? self::firstName($user).' ••'.substr($digits, -2)
            : self::firstName($user);
    }

    // ------------------------------------------------------------------ codes and links

    /**
     * The customer's code, created the first time it is needed and never regenerated afterwards.
     */
    public function codeFor(User $user): ReferralCode
    {
        $existing = ReferralCode::query()->where('user_id', $user->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        for ($attempt = 0; $attempt < 8; $attempt++) {
            try {
                return ReferralCode::query()->create([
                    'user_id' => $user->id,
                    'code' => self::generateCodeString(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $raced = ReferralCode::query()->where('user_id', $user->id)->first();
                if ($raced !== null) {
                    return $raced;
                }
            }
        }

        throw new \RuntimeException('Could not generate a unique referral code.');
    }

    public function findCode(?string $raw): ?ReferralCode
    {
        $code = self::normalizeCode($raw);
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            return null;
        }

        return ReferralCode::query()->where('code', $code)->first();
    }

    public function linkFor(ReferralCode $code): string
    {
        return public_route('referral.link', ['code' => $code->code]);
    }

    /**
     * The WhatsApp message: the admin template (or the built-in default) with the live reward amounts. The
     * reward is only mentioned while the friend actually gets one.
     */
    public function shareMessageFor(ReferralCode $code): string
    {
        $brand = brand()->name();
        $link = $this->linkFor($code);
        $friendReward = ReferralSettings::referredRewardPaise();
        $reward = $friendReward > 0 ? self::formatRupees($friendReward) : '';
        $template = ReferralSettings::shareMessageTemplate();

        if ($template === '') {
            $template = $friendReward > 0
                ? 'Order fresh produce from {brand} and get {reward} in your wallet! Use my code {code} {link}'
                : 'Order fresh produce from {brand} with my code {code} {link}';
        }

        $message = strtr($template, [
            '{brand}' => $brand,
            '{code}' => $code->code,
            '{link}' => $link,
            '{reward}' => $reward,
        ]);

        if (! str_contains($template, '{link}')) {
            $message .= "\n".$link;
        }

        return trim($message);
    }

    public function whatsappShareUrl(ReferralCode $code): string
    {
        return 'https://wa.me/?text='.rawurlencode($this->shareMessageFor($code));
    }

    /**
     * Remember a valid code in the session and a 30-day first-party cookie. Invalid codes are ignored silently.
     */
    public function rememberCode(Request $request, ?string $raw): bool
    {
        if (! ReferralSettings::enabled()) {
            return false;
        }

        $code = $this->findCode($raw);
        if ($code === null) {
            return false;
        }

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $code->code);
        }

        Cookie::queue(Cookie::make(self::COOKIE_NAME, $code->code, self::COOKIE_MINUTES, null, null, null, true, false, 'lax'));

        return true;
    }

    public function rememberedCode(?Request $request = null): ?string
    {
        $request ??= request();
        $raw = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        $raw = is_string($raw) && $raw !== '' ? $raw : $request->cookie(self::COOKIE_NAME);

        return is_string($raw) && self::isWellFormed($raw) ? self::normalizeCode($raw) : null;
    }

    public function forgetRememberedCode(?Request $request = null): void
    {
        $request ??= request();
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
        Cookie::queue(Cookie::forget(self::COOKIE_NAME));
    }

    // ------------------------------------------------------------------ attaching

    public function referralFor(User $referred): ?Referral
    {
        return Referral::query()->where('referred_user_id', $referred->id)->first();
    }

    /**
     * Whether this customer may still enter a code: the program is on, they have no referral and no paid order.
     */
    public function canEnterCode(User $user): bool
    {
        return ReferralSettings::enabled()
            && $user->customerProfile !== null
            && $this->referralFor($user) === null
            && ! $this->hasPaidOrder($user);
    }

    /**
     * Attach a referral code to a customer. All rules live here; the UI only shows the returned message.
     * Idempotent: the same customer and code again returns the existing referral.
     *
     * @return array{ok: bool, message: string, referral: ?Referral}
     */
    public function attach(User $referred, ?string $rawCode, string $channel = 'checkout'): array
    {
        $code = self::normalizeCode($rawCode);

        if (! ReferralSettings::enabled()) {
            return $this->rejectAttempt($referred, $code, $channel, 'disabled', 'Referral codes are not available right now.');
        }

        $codeRow = $this->findCode($code);
        if ($codeRow === null) {
            return $this->rejectAttempt($referred, $code, $channel, 'invalid_code', "That referral code doesn't look right. Check it and try again.");
        }

        $existing = $this->referralFor($referred);
        if ($existing !== null) {
            if ($existing->code_used === $codeRow->code) {
                return ['ok' => true, 'message' => 'Referral code applied.', 'referral' => $existing];
            }

            return $this->rejectAttempt($referred, $code, $channel, 'already_referred', 'A referral code is already applied to your account.');
        }

        $referrer = $codeRow->user;
        if ($referrer === null || $this->isSameCustomer($referrer, $referred)) {
            return $this->rejectAttempt($referred, $code, $channel, 'self_referral', "You can't use your own referral code.");
        }

        if ($this->hasPaidOrder($referred)) {
            return $this->rejectAttempt($referred, $code, $channel, 'already_ordered', 'Referral codes can only be used before your first order.');
        }

        try {
            $referral = Referral::query()->create([
                'referrer_id' => $referrer->id,
                'referred_user_id' => $referred->id,
                'code_used' => $codeRow->code,
                'status' => ReferralStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            $raced = $this->referralFor($referred);

            return $raced !== null && $raced->code_used === $codeRow->code
                ? ['ok' => true, 'message' => 'Referral code applied.', 'referral' => $raced]
                : $this->rejectAttempt($referred, $code, $channel, 'already_referred', 'A referral code is already applied to your account.');
        }

        $this->forgetRememberedCode();

        AuditLogger::withContext(fn () => $this->auditLogger->log(
            action: 'referral.attached',
            subject: $referral,
            targetLabel: $codeRow->code,
            newState: ['channel' => $channel, 'referrer_id' => $referrer->id, 'referred_user_id' => $referred->id],
        ), $referred->id);

        return ['ok' => true, 'message' => 'Referral code applied.', 'referral' => $referral];
    }

    /**
     * Same account, or the same canonical mobile number (primary or alternate) on both sides.
     */
    private function isSameCustomer(User $referrer, User $referred): bool
    {
        if ($referrer->id === $referred->id) {
            return true;
        }

        $numbers = fn (User $user): array => array_values(array_filter([
            $this->mobiles->canonical($user->mobile_number),
            $this->mobiles->canonical($user->customerProfile?->alternate_mobile_number),
        ]));

        return array_intersect($numbers($referrer), $numbers($referred)) !== [];
    }

    private function hasPaidOrder(User $user): bool
    {
        $profileId = $user->customerProfile?->id;
        if ($profileId === null) {
            return false;
        }

        return Order::query()
            ->where('customer_profile_id', $profileId)
            ->whereIn('payment_status', [
                OrderPaymentStatus::Paid->value,
                OrderPaymentStatus::PartiallyRefunded->value,
                OrderPaymentStatus::Refunded->value,
            ])
            ->exists();
    }

    /**
     * @return array{ok: bool, message: string, referral: ?Referral}
     */
    private function rejectAttempt(User $referred, string $code, string $channel, string $reasonKey, string $message): array
    {
        AuditLogger::withContext(fn () => $this->auditLogger->log(
            action: 'referral.attach_rejected',
            targetLabel: $code !== '' ? mb_substr($code, 0, 32) : null,
            newState: ['channel' => $channel, 'referred_user_id' => $referred->id, 'rejected_reason' => $reasonKey],
            reason: $message,
        ), $referred->id);

        return ['ok' => false, 'message' => $message, 'referral' => null];
    }

    // ------------------------------------------------------------------ qualify and reward

    /**
     * Called inside the delivery transaction with the order row locked. Pays the referral once, when this is the
     * referred customer's first delivered order. Replays and later orders do nothing.
     */
    public function qualifyAndReward(Order $order, ?User $actor = null): ?Referral
    {
        $referredUser = $order->customerProfile?->user;
        if ($referredUser === null) {
            return null;
        }

        return DB::transaction(function () use ($order, $referredUser, $actor): ?Referral {
            $referral = Referral::query()->where('referred_user_id', $referredUser->id)->lockForUpdate()->first();
            if ($referral === null || $referral->status !== ReferralStatus::Pending) {
                return null;
            }

            $earlierDelivered = Order::query()
                ->where('customer_profile_id', $order->customer_profile_id)
                ->where('id', '!=', $order->id)
                ->where('delivery_status', OrderDeliveryStatus::Delivered->value)
                ->exists();
            if ($earlierDelivered) {
                return null;
            }

            $minimum = ReferralSettings::minimumFirstOrderPaise();
            $remaining = $this->remainingItemsPaise($order);

            if ($remaining <= 0 || $remaining < $minimum) {
                return $this->markRejected($referral, $order, $remaining <= 0
                    ? 'The first delivered order was refunded in full.'
                    : 'The first delivered order was below the minimum of '.self::formatRupees($minimum).'.');
            }

            $cap = ReferralSettings::maxRewardsPerReferrer();
            if ($cap > 0 && Referral::query()->where('referrer_id', $referral->referrer_id)->where('status', ReferralStatus::Rewarded->value)->count() >= $cap) {
                return $this->markRejected($referral, $order, 'The referrer reached the reward limit of '.$cap.'.');
            }

            $referrer = $referral->referrer;
            if ($referrer === null) {
                return null;
            }

            $referrerReward = ReferralSettings::referrerRewardPaise();
            $referredReward = ReferralSettings::referredRewardPaise();

            if ($referrerReward > 0) {
                $this->wallets->credit(
                    $referrer,
                    $referrerReward,
                    WalletTransactionSource::Referral,
                    self::creditKey($referral, 'referrer'),
                    'Referral reward — '.self::firstName($referredUser).' joined and got their first delivery',
                );
            }

            if ($referredReward > 0) {
                $this->wallets->credit(
                    $referredUser,
                    $referredReward,
                    WalletTransactionSource::Referral,
                    self::creditKey($referral, 'referred'),
                    "Referral reward — welcome credit for your first delivery with a friend's code",
                    $order,
                    null,
                    $actor,
                );
            }

            $now = now();
            $referral->update([
                'status' => ReferralStatus::Rewarded,
                'first_order_id' => $order->id,
                'referrer_reward_paise' => $referrerReward,
                'referred_reward_paise' => $referredReward,
                'qualified_at' => $now,
                'rewarded_at' => $now,
            ]);

            $this->auditLogger->log(
                action: 'referral.rewarded',
                subject: $referral,
                targetLabel: $order->order_code,
                newState: [
                    'referrer_reward_paise' => $referrerReward,
                    'referred_reward_paise' => $referredReward,
                    'referrer_id' => $referral->referrer_id,
                    'referred_user_id' => $referral->referred_user_id,
                ],
            );

            return $referral->fresh();
        }, 5);
    }

    private function markRejected(Referral $referral, Order $order, string $reason): Referral
    {
        $referral->update([
            'status' => ReferralStatus::Rejected,
            'first_order_id' => $order->id,
            'rejected_reason' => mb_substr($reason, 0, 255),
        ]);

        $this->auditLogger->log(
            action: 'referral.rejected_at_delivery',
            subject: $referral,
            targetLabel: $order->order_code,
            newState: ['rejected_reason' => $reason],
            reason: $reason,
        );

        return $referral->fresh();
    }

    /**
     * Items total of the order (after discounts, without delivery) that has not been refunded.
     */
    private function remainingItemsPaise(Order $order): int
    {
        $refundedByItem = $this->cashback->processedRefundedMerchandiseByItem($order);

        return (int) OrderItem::query()
            ->where('order_id', $order->id)
            ->where('net_line_paise', '>', 0)
            ->get(['id', 'net_line_paise'])
            ->sum(fn (OrderItem $item): int => max(0, (int) $item->net_line_paise - (int) ($refundedByItem[$item->id] ?? 0)));
    }

    // ------------------------------------------------------------------ reversal

    /**
     * After a refund is processed: when the referred customer's rewarded first order was refunded in full (or
     * returned), or what is left fell below the minimum, take both rewards back. Never below zero; the shortfall
     * is written to the audit log by the wallet. Partial refunds above the minimum change nothing.
     */
    public function reverseForProcessedRefund(Order $order, OrderRefund $refund, ?User $actor = null): ?Referral
    {
        $referralId = Referral::query()
            ->where('first_order_id', $order->id)
            ->where('status', ReferralStatus::Rewarded->value)
            ->value('id');

        if ($referralId === null) {
            return null;
        }

        return DB::transaction(function () use ($referralId, $order, $refund, $actor): ?Referral {
            $referral = Referral::query()->whereKey($referralId)->lockForUpdate()->first();
            if ($referral === null || $referral->status !== ReferralStatus::Rewarded) {
                return null;
            }

            $minimum = ReferralSettings::minimumFirstOrderPaise();
            $remaining = $this->remainingItemsPaise($order);
            $trigger = (string) $refund->trigger_type;

            if ($remaining > 0 && ($minimum <= 0 || $remaining >= $minimum)) {
                return null;
            }

            $outcome = match (true) {
                $trigger === 'cancellation' => 'was cancelled after delivery',
                $trigger === 'delivery_failure' => 'was returned',
                $remaining <= 0 => 'was refunded',
                default => 'was partially refunded',
            };

            $shortfall = 0;
            $referrer = $referral->referrer;
            $referredUser = $referral->referredUser;

            if ($referrer !== null && (int) $referral->referrer_reward_paise > 0) {
                $result = $this->wallets->reverse(
                    $referrer,
                    (int) $referral->referrer_reward_paise,
                    self::reversalKey($referral, 'referrer'),
                    "Referral reward reversed — friend's order {$order->order_code} {$outcome}",
                    null,
                    $refund,
                    $actor,
                    "Referral reward partly reversed — friend's order {$order->order_code} {$outcome} (part of it was already spent)",
                    WalletTransactionSource::Referral,
                );
                $shortfall += $result['shortfall_paise'];
            }

            if ($referredUser !== null && (int) $referral->referred_reward_paise > 0) {
                $result = $this->wallets->reverse(
                    $referredUser,
                    (int) $referral->referred_reward_paise,
                    self::reversalKey($referral, 'referred'),
                    "Referral reward reversed — your order {$order->order_code} {$outcome}",
                    $order,
                    $refund,
                    $actor,
                    "Referral reward partly reversed — your order {$order->order_code} {$outcome} (part of it was already spent)",
                    WalletTransactionSource::Referral,
                );
                $shortfall += $result['shortfall_paise'];
            }

            $referral->update(['status' => ReferralStatus::Reversed]);

            $this->auditLogger->log(
                action: 'referral.reversed',
                subject: $referral,
                targetLabel: $order->order_code,
                newState: ['outcome' => $outcome, 'shortfall_paise' => $shortfall, 'order_refund_id' => $refund->id],
            );

            return $referral->fresh();
        }, 5);
    }

    // ------------------------------------------------------------------ admin actions

    /**
     * Reject a pending referral so it never pays. There is deliberately no "pay now" action.
     *
     * @throws ValidationException
     */
    public function reject(User $actor, Referral $referral, string $reason): Referral
    {
        if (! $actor->can('referral.manage')) {
            abort(403);
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'Give a reason of 3 to 255 characters.']);
        }

        return DB::transaction(function () use ($referral, $reason): Referral {
            $locked = Referral::query()->whereKey($referral->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReferralStatus::Pending) {
                throw ValidationException::withMessages(['reason' => 'Only a pending referral can be rejected.']);
            }

            $locked->update(['status' => ReferralStatus::Rejected, 'rejected_reason' => $reason]);

            $this->auditLogger->log(
                action: 'referral.rejected',
                subject: $locked,
                targetLabel: $locked->code_used,
                previousState: ['status' => ReferralStatus::Pending->value],
                newState: ['status' => ReferralStatus::Rejected->value],
                reason: $reason,
            );

            return $locked->fresh();
        }, 5);
    }

    // ------------------------------------------------------------------ read models

    /**
     * Everything the customer's Refer & Earn page shows. Other customers appear by masked name only.
     *
     * @return array{code: string, link: string, whatsapp_url: string, share_message: string, referrer_reward_paise: int, friend_reward_paise: int, stats: array{joined: int, rewarded: int, pending: int, earned_paise: int}, rows: Collection<int, array{name: string, status: ReferralStatus, amount_paise: int, date: ?Carbon}>}
     */
    public function summaryFor(User $user): array
    {
        $code = $this->codeFor($user);

        $counts = Referral::query()
            ->where('referrer_id', $user->id)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(referrer_reward_paise), 0) as reward_paise')
            ->groupBy('status')
            ->get()
            ->keyBy(fn ($row): string => $row->status instanceof ReferralStatus ? $row->status->value : (string) $row->status);

        $count = fn (ReferralStatus $status): int => (int) ($counts->get($status->value)->total ?? 0);

        $rows = Referral::query()
            ->with('referredUser:id,name,mobile_number')
            ->where('referrer_id', $user->id)
            ->where('status', '!=', ReferralStatus::Rejected->value)
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (Referral $referral): array => [
                'name' => self::maskedName($referral->referredUser),
                'status' => $referral->status,
                'amount_paise' => $referral->status === ReferralStatus::Pending
                    ? ReferralSettings::referrerRewardPaise()
                    : (int) $referral->referrer_reward_paise,
                'date' => $referral->created_at,
            ]);

        return [
            'code' => $code->code,
            'link' => $this->linkFor($code),
            'whatsapp_url' => $this->whatsappShareUrl($code),
            'share_message' => $this->shareMessageFor($code),
            'referrer_reward_paise' => ReferralSettings::referrerRewardPaise(),
            'friend_reward_paise' => ReferralSettings::referredRewardPaise(),
            'stats' => [
                'joined' => (int) $counts->except([ReferralStatus::Rejected->value])->sum('total'),
                'rewarded' => $count(ReferralStatus::Rewarded),
                'pending' => $count(ReferralStatus::Pending),
                'earned_paise' => (int) ($counts->get(ReferralStatus::Rewarded->value)->reward_paise ?? 0),
            ],
            'rows' => $rows,
        ];
    }

    /**
     * What the checkout shows for the referral box. Hidden unless the program is on and the customer either may
     * still enter a code or has one pending.
     *
     * @return array{state: string, code: string, prefill: string, friend_reward_paise: int}
     */
    public function checkoutStateFor(?User $user): array
    {
        $hidden = ['state' => 'hidden', 'code' => '', 'prefill' => '', 'friend_reward_paise' => 0];

        if ($user === null || $user->customerProfile === null || ! ReferralSettings::enabled()) {
            return $hidden;
        }

        $existing = $this->referralFor($user);
        if ($existing !== null) {
            return $existing->status === ReferralStatus::Pending
                ? ['state' => 'applied', 'code' => $existing->code_used, 'prefill' => '', 'friend_reward_paise' => ReferralSettings::referredRewardPaise()]
                : $hidden;
        }

        if ($this->hasPaidOrder($user)) {
            return $hidden;
        }

        return ['state' => 'entry', 'code' => '', 'prefill' => (string) $this->rememberedCode(), 'friend_reward_paise' => 0];
    }

    /**
     * The line the order confirmation adds for a referred customer whose referral is still pending, or null.
     */
    public function confirmationNoticeFor(?User $user): ?string
    {
        if ($user === null || ! ReferralSettings::enabled()) {
            return null;
        }

        $referral = $this->referralFor($user);
        $reward = ReferralSettings::referredRewardPaise();

        if ($referral === null || $referral->status !== ReferralStatus::Pending || $reward <= 0) {
            return null;
        }

        return 'Referral applied — you\'ll get '.self::formatRupees($reward).' in your wallet after your first delivery.';
    }

    /**
     * Admin order page: is this the first order of a referred customer, and where does that referral stand?
     *
     * @return array{status: ReferralStatus, referrer_name: string, referrer_reward_paise: int, friend_reward_paise: int}|null
     */
    public function adminNoticeFor(Order $order): ?array
    {
        $profile = $order->customerProfile;
        if ($profile === null) {
            return null;
        }

        $referral = Referral::query()->with('referrer:id,name')->where('referred_user_id', $profile->user_id)->first();
        if ($referral === null) {
            return null;
        }

        $isFirstOrder = $referral->first_order_id === $order->id
            || ($referral->first_order_id === null
                && ! Order::query()->where('customer_profile_id', $order->customer_profile_id)->where('id', '<', $order->id)->exists());

        if (! $isFirstOrder) {
            return null;
        }

        $pending = $referral->status === ReferralStatus::Pending;

        return [
            'status' => $referral->status,
            'referrer_name' => (string) $referral->referrer?->name,
            'referrer_reward_paise' => $pending ? ReferralSettings::referrerRewardPaise() : (int) $referral->referrer_reward_paise,
            'friend_reward_paise' => $pending ? ReferralSettings::referredRewardPaise() : (int) $referral->referred_reward_paise,
        ];
    }

    /**
     * The admin customer page panel: their code, who referred them, whom they referred and what they earned.
     *
     * @return array{code: ?string, referred_by: ?Referral, referred: Collection<int, Referral>, earned_paise: int}
     */
    public function adminPanelFor(CustomerProfile $profile): array
    {
        $user = $profile->user;

        $referred = Referral::query()
            ->with(['referredUser:id,name', 'referredUser.customerProfile:id,user_id,customer_code'])
            ->where('referrer_id', $user->id)
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get();

        return [
            'code' => ReferralCode::query()->where('user_id', $user->id)->value('code'),
            'referred_by' => Referral::query()->with('referrer:id,name')->where('referred_user_id', $user->id)->first(),
            'referred' => $referred,
            'earned_paise' => (int) Referral::query()
                ->where('referrer_id', $user->id)
                ->where('status', ReferralStatus::Rewarded->value)
                ->sum('referrer_reward_paise'),
        ];
    }
}
