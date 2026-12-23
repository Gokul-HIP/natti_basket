<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\ReferralStatus;
use App\Enums\WalletTransactionSource;
use App\Enums\WalletTransactionType;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Storefront\Register;
use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\OrderCashbackService;
use App\Services\OrderFulfillmentService;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsReferralScenarios;
use Tests\TestCase;

/**
 * Referral program rules: codes, attaching, the one-time reward on the first delivered order and its reversal.
 * Orders go through the real sandbox checkout and the real delivery and refund services.
 */
class ReferralProgramTest extends TestCase
{
    use BuildsReferralScenarios;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));

        $this->setUpReferralScenarios();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ codes

    public function test_codes_use_the_unambiguous_format_are_unique_and_never_change(): void
    {
        $service = app(ReferralService::class);

        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^NB-REF-[A-HJ-NP-Z2-9]{6}$/', ReferralService::generateCodeString());
        }

        [$first] = $this->makeCustomer('RF-C1');
        [$second] = $this->makeCustomer('RF-C2');

        $code = $service->codeFor($first);
        $this->assertSame($code->code, $service->codeFor($first)->code, 'The code is created once and reused.');
        $this->assertSame($code->id, $service->codeFor($first->fresh())->id);
        $this->assertNotSame($code->code, $service->codeFor($second)->code);
        $this->assertSame(2, ReferralCode::query()->count());
        $this->assertSame($code->code, ReferralService::normalizeCode('  '.strtolower($code->code).' '));
        $this->assertFalse(ReferralService::isWellFormed('NB-REF-ABC0O1'));
    }

    // ------------------------------------------------------------------ attaching

    public function test_attach_creates_a_pending_referral_once_and_is_idempotent(): void
    {
        $this->configure();
        [$referrer] = $this->makeCustomer('RF-A1');
        [$friend] = $this->makeCustomer('RF-A2');
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        $result = app(ReferralService::class)->attach($friend, strtolower($code));
        $this->assertTrue($result['ok']);
        $referral = $result['referral'];
        $this->assertSame(ReferralStatus::Pending, $referral->status);
        $this->assertSame($referrer->id, $referral->referrer_id);
        $this->assertSame($code, $referral->code_used);

        $again = app(ReferralService::class)->attach($friend, $code);
        $this->assertTrue($again['ok']);
        $this->assertSame($referral->id, $again['referral']->id);
        $this->assertSame(1, Referral::query()->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'referral.attached')->count());
    }

    public function test_attach_rejects_disabled_invalid_self_same_mobile_already_ordered_and_already_referred(): void
    {
        $service = app(ReferralService::class);
        [$referrer, $referrerProfile] = $this->makeCustomer('RF-R1', '9876512345');
        $code = $service->codeFor($referrer)->code;
        [$friend] = $this->makeCustomer('RF-R2');

        $disabled = $service->attach($friend, $code);
        $this->assertFalse($disabled['ok']);
        $this->assertSame('Referral codes are not available right now.', $disabled['message']);

        $this->configure();

        $invalid = $service->attach($friend, 'NB-REF-ZZZZZZ');
        $this->assertFalse($invalid['ok']);
        $this->assertSame("That referral code doesn't look right. Check it and try again.", $invalid['message']);
        $this->assertFalse($service->attach($friend, 'garbage')['ok']);

        $self = $service->attach($referrer, $code);
        $this->assertFalse($self['ok']);
        $this->assertSame("You can't use your own referral code.", $self['message']);

        [$sameNumber, $sameNumberProfile] = $this->makeCustomer('RF-R3');
        $sameNumberProfile->update(['alternate_mobile_number' => '+91 98765 12345']);
        $this->assertFalse($service->attach($sameNumber->fresh(['customerProfile']), $code)['ok'], 'The same canonical mobile number counts as the same customer.');

        [$buyer, $buyerProfile] = $this->makeCustomer('RF-R4');
        $this->placeOrder($buyer, $buyerProfile, 'rf-r4');
        $ordered = $service->attach($buyer, $code);
        $this->assertFalse($ordered['ok']);
        $this->assertSame('Referral codes can only be used before your first order.', $ordered['message']);

        $this->assertTrue($service->attach($friend, $code)['ok']);
        [$other] = $this->makeCustomer('RF-R5');
        $otherCode = $service->codeFor($other)->code;
        $already = $service->attach($friend, $otherCode);
        $this->assertFalse($already['ok']);
        $this->assertSame('A referral code is already applied to your account.', $already['message']);

        $this->assertSame(1, Referral::query()->count());
        $reasons = AdminAuditLog::query()->where('action', 'referral.attach_rejected')->get()
            ->map(fn (AdminAuditLog $log): string => (string) ($log->new_state['rejected_reason'] ?? ''))
            ->all();
        foreach (['disabled', 'invalid_code', 'self_referral', 'already_ordered', 'already_referred'] as $reason) {
            $this->assertContains($reason, $reasons);
        }
    }

    // ------------------------------------------------------------------ share link, cookie and session

    public function test_share_link_stores_the_code_in_session_and_a_cookie_and_ignores_invalid_codes(): void
    {
        $this->configure();
        [$referrer] = $this->makeCustomer('RF-L1');
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        $this->get('/r/'.$code)
            ->assertRedirect(route('storefront.register'))
            ->assertSessionHas(ReferralService::SESSION_KEY, $code)
            ->assertCookie(ReferralService::COOKIE_NAME, $code);

        // The test app instance is reused between requests, so drop the cookie the first request queued.
        $this->flushSession();
        app('cookie')->flushQueuedCookies();
        $this->get('/r/NB-REF-ZZZZZZ')
            ->assertRedirect(route('storefront.register'))
            ->assertSessionMissing(ReferralService::SESSION_KEY)
            ->assertCookieMissing(ReferralService::COOKIE_NAME);

        $this->get('/?ref='.$code)
            ->assertSessionHas(ReferralService::SESSION_KEY, $code)
            ->assertCookie(ReferralService::COOKIE_NAME, $code);

        $this->flushSession();
        $this->get('/?ref=nonsense')->assertSessionMissing(ReferralService::SESSION_KEY);

        $this->get('/r/'.$code);
        $this->get(route('storefront.register'))->assertOk()->assertSee($code, false);
    }

    public function test_share_link_does_nothing_while_the_program_is_off(): void
    {
        [$referrer] = $this->makeCustomer('RF-L2');
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        $this->get('/r/'.$code)->assertSessionMissing(ReferralService::SESSION_KEY);
    }

    public function test_sign_up_prefills_validates_and_attaches_the_remembered_code(): void
    {
        $this->configure();
        [$referrer] = $this->makeCustomer('RF-S1');
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        $fields = [
            'name' => 'Priya Sharma',
            'mobile_number' => '9811122233',
            'email' => 'priya.referral@example.test',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'terms' => true,
        ];

        Livewire::test(Register::class)
            ->set($fields)
            ->set('referral_code', 'NB-REF-ZZZZZZ')
            ->call('register')
            ->assertHasErrors(['referral_code']);
        $this->assertSame(0, Referral::query()->count());
        $this->assertSame(0, User::query()->where('email', 'priya.referral@example.test')->count());

        Livewire::test(Register::class)
            ->set($fields)
            ->set('referral_code', strtolower($code))
            ->call('register')
            ->assertHasNoErrors();

        $friend = User::query()->where('email', 'priya.referral@example.test')->firstOrFail();
        $referral = Referral::query()->sole();
        $this->assertSame($friend->id, $referral->referred_user_id);
        $this->assertSame($referrer->id, $referral->referrer_id);
        $this->assertSame(ReferralStatus::Pending, $referral->status);
    }

    // ------------------------------------------------------------------ qualify and reward

    public function test_first_delivered_order_pays_the_referrer_once_and_replays_do_nothing(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-Q1');

        $order = $this->placeOrder($friend, $friendProfile, 'rf-q1');
        $this->assertSame(ReferralStatus::Pending, Referral::query()->sole()->status, 'Nothing is paid before delivery.');
        $this->assertSame(0, app(WalletService::class)->balancePaise($referrer));

        $this->deliver($order);
        app(ReferralService::class)->qualifyAndReward($order->fresh());
        app(ReferralService::class)->qualifyAndReward($order->fresh());

        $referral = Referral::query()->sole();
        $this->assertSame(ReferralStatus::Rewarded, $referral->status);
        $this->assertSame($order->id, $referral->first_order_id);
        $this->assertSame(5000, (int) $referral->referrer_reward_paise);
        $this->assertSame(0, (int) $referral->referred_reward_paise);
        $this->assertNotNull($referral->rewarded_at);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));
        $this->assertSame(0, app(WalletService::class)->balancePaise($friend), 'A friend reward of 0 pays only the referrer.');

        $row = WalletTransaction::query()->where('idempotency_key', 'referral-referrer-'.$referral->id)->sole();
        $this->assertSame(WalletTransactionSource::Referral, $row->source);
        $this->assertSame(WalletTransactionType::Credit, $row->type);
        $this->assertNull($row->order_id, "The friend's order is never linked on the referrer's wallet.");
        $this->assertSame('Referral reward — '.ReferralService::firstName($friend).' joined and got their first delivery', $row->note);
        $this->assertSame(1, WalletTransaction::query()->where('source', WalletTransactionSource::Referral->value)->count());
        $this->assertSame('Referral reward', $row->customerSourceLabel(false));

        $second = $this->placeOrder($friend, $friendProfile, 'rf-q1-second');
        $this->deliver($second);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer), 'Only the first delivered order pays.');
    }

    public function test_both_rewards_are_snapshotted_at_delivery_and_the_friend_is_paid_too(): void
    {
        $this->configure(referrer: 5000, friend: 2000);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-Q2');
        $order = $this->placeOrder($friend, $friendProfile, 'rf-q2');

        $this->configure(referrer: 7000, friend: 3000);
        $this->deliver($order);
        $this->configure(referrer: 100, friend: 100);

        $referral = Referral::query()->sole();
        $this->assertSame(7000, (int) $referral->referrer_reward_paise);
        $this->assertSame(3000, (int) $referral->referred_reward_paise);
        $this->assertSame(7000, app(WalletService::class)->balancePaise($referrer));
        $this->assertSame(3000, app(WalletService::class)->balancePaise($friend));

        $friendRow = WalletTransaction::query()->where('idempotency_key', 'referral-referred-'.$referral->id)->sole();
        $this->assertSame($order->id, $friendRow->order_id, "The friend's own row may link their own order.");
    }

    public function test_a_first_order_below_the_minimum_never_pays(): void
    {
        $this->configure(referrer: 5000, friend: 2000, min: self::PRICE_PAISE + 1);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-Q3');
        $this->deliver($this->placeOrder($friend, $friendProfile, 'rf-q3'));

        $referral = Referral::query()->sole();
        $this->assertSame(ReferralStatus::Rejected, $referral->status);
        $this->assertStringContainsString('below the minimum', (string) $referral->rejected_reason);
        $this->assertSame(0, app(WalletService::class)->balancePaise($referrer));
        $this->assertSame(0, app(WalletService::class)->balancePaise($friend));
    }

    public function test_an_order_exactly_at_the_minimum_pays(): void
    {
        $this->configure(referrer: 5000, friend: 0, min: self::PRICE_PAISE);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-Q4');
        $this->deliver($this->placeOrder($friend, $friendProfile, 'rf-q4'));

        $this->assertSame(ReferralStatus::Rewarded, Referral::query()->sole()->status);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));
    }

    public function test_a_cancelled_first_order_keeps_the_referral_pending_for_the_next_delivered_order(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-Q5');

        $cancelled = $this->placeOrder($friend, $friendProfile, 'rf-q5-a');
        app(OrderFulfillmentService::class)->cancelOrder($this->superAdmin, $cancelled->fresh(), 'Customer asked');
        $this->assertSame(ReferralStatus::Pending, Referral::query()->sole()->status);
        $this->assertSame(0, app(WalletService::class)->balancePaise($referrer));

        $next = $this->placeOrder($friend, $friendProfile, 'rf-q5-b');
        $this->deliver($next);

        $referral = Referral::query()->sole();
        $this->assertSame(ReferralStatus::Rewarded, $referral->status);
        $this->assertSame($next->id, $referral->first_order_id);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));
    }

    public function test_the_per_referrer_cap_rejects_further_rewards(): void
    {
        $this->configure(referrer: 5000, friend: 0, cap: 1);
        [$referrer] = $this->makeCustomer('RF-Q6');
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        foreach (['RF-Q6A', 'RF-Q6B'] as $customerCode) {
            [$friend, $friendProfile] = $this->makeCustomer($customerCode);
            $this->assertTrue(app(ReferralService::class)->attach($friend, $code)['ok']);
            $this->deliver($this->placeOrder($friend, $friendProfile, strtolower($customerCode)));
        }

        $this->assertSame(1, Referral::query()->where('status', ReferralStatus::Rewarded->value)->count());
        $rejected = Referral::query()->where('status', ReferralStatus::Rejected->value)->sole();
        $this->assertStringContainsString('reward limit', (string) $rejected->rejected_reason);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));
    }

    public function test_admin_order_screen_delivery_pays_the_referral(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-Q7');
        $order = $this->placeOrder($friend, $friendProfile, 'rf-q7');
        $order->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);

        Livewire::actingAs($this->superAdmin)
            ->test(AdminOrderShow::class, ['order' => $order])
            ->call('markDelivered');

        $this->assertSame(ReferralStatus::Rewarded, Referral::query()->sole()->status);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));
    }

    // ------------------------------------------------------------------ reversal

    public function test_a_full_refund_reverses_both_rewards_with_readable_reasons_and_leaves_cashback_totals_alone(): void
    {
        $this->configure(referrer: 5000, friend: 2000);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-V1');
        $order = $this->placeOrder($friend, $friendProfile, 'rf-v1');
        $this->deliver($order);
        $wallets = app(WalletService::class);
        $this->assertSame(5000, $wallets->balancePaise($referrer));
        $this->assertSame(2000, $wallets->balancePaise($friend));

        $refund = $this->refundAndApprove($order->fresh(), self::PRICE_PAISE, 'rf-v1-refund');
        app(ReferralService::class)->reverseForProcessedRefund($order->fresh(), $refund->fresh());

        $referral = Referral::query()->sole();
        $this->assertSame(ReferralStatus::Reversed, $referral->status);
        $this->assertSame(0, $wallets->balancePaise($referrer));
        $this->assertSame(0, $wallets->balancePaise($friend));

        $reversals = WalletTransaction::query()
            ->where('source', WalletTransactionSource::Referral->value)
            ->where('type', WalletTransactionType::Debit->value)
            ->get();
        $this->assertCount(2, $reversals);
        $referrerRow = $reversals->firstWhere('wallet_id', $wallets->walletFor($referrer)->id);
        $this->assertSame("Referral reward reversed — friend's order {$order->order_code} was refunded", $referrerRow->displayNote());
        $this->assertSame('Referral reversal', $referrerRow->customerSourceLabel(true));
        $this->assertStringContainsString("your order {$order->order_code} was refunded", (string) $reversals->firstWhere('wallet_id', $wallets->walletFor($friend)->id)->displayNote());

        $this->assertSame(0, app(OrderCashbackService::class)->ledgerTotals()['reversed_paise'], 'Referral reversals are not cashback reversals.');

        $this->assertSame(2, WalletTransaction::query()->where('source', WalletTransactionSource::Referral->value)->where('type', WalletTransactionType::Debit->value)->count());
    }

    public function test_reversal_never_goes_below_zero_and_logs_the_shortfall(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-V2');
        $order = $this->placeOrder($friend, $friendProfile, 'rf-v2');
        $this->deliver($order);
        $wallets = app(WalletService::class);
        $wallets->debit($referrer, 3000, WalletTransactionSource::AdminAdjustment, 'rf-v2-spent', 'Spent');

        $this->refundAndApprove($order->fresh(), self::PRICE_PAISE, 'rf-v2-refund');

        $this->assertSame(ReferralStatus::Reversed, Referral::query()->sole()->status);
        $this->assertSame(0, $wallets->balancePaise($referrer));
        $this->assertSame(0, (int) $wallets->walletFor($referrer)->fresh()->balance_paise);
        $row = WalletTransaction::query()->where('source', WalletTransactionSource::Referral->value)->where('type', WalletTransactionType::Debit->value)->sole();
        $this->assertSame(2000, (int) $row->amount_paise);
        $this->assertStringContainsString('already spent', (string) $row->note);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'wallet.reversal_shortfall')->count());
    }

    public function test_a_partial_refund_keeps_the_reward_unless_the_rest_falls_below_the_minimum(): void
    {
        $this->configure(referrer: 5000, friend: 0, min: 0);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-V3');
        $order = $this->placeOrder($friend, $friendProfile, 'rf-v3');
        $this->deliver($order);

        $this->refundAndApprove($order->fresh(), 40000, 'rf-v3-part');
        $this->assertSame(ReferralStatus::Rewarded, Referral::query()->sole()->status);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));

        $this->refundAndApprove($order->fresh(), 60000, 'rf-v3-rest');
        $this->assertSame(ReferralStatus::Reversed, Referral::query()->sole()->status);
        $this->assertSame(0, app(WalletService::class)->balancePaise($referrer));
    }

    public function test_a_partial_refund_below_the_minimum_reverses_the_reward(): void
    {
        $this->configure(referrer: 5000, friend: 0, min: 80000);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-V4');
        $order = $this->placeOrder($friend, $friendProfile, 'rf-v4');
        $this->deliver($order);
        $this->assertSame(5000, app(WalletService::class)->balancePaise($referrer));

        $this->refundAndApprove($order->fresh(), 40000, 'rf-v4-part');

        $this->assertSame(ReferralStatus::Reversed, Referral::query()->sole()->status);
        $this->assertSame(0, app(WalletService::class)->balancePaise($referrer));
        $row = WalletTransaction::query()->where('source', WalletTransactionSource::Referral->value)->where('type', WalletTransactionType::Debit->value)->sole();
        $this->assertStringContainsString('was partially refunded', (string) $row->note);
    }

    // ------------------------------------------------------------------ settings and admin actions

    public function test_settings_update_needs_the_permission_and_is_audited(): void
    {
        $settings = app(ReferralSettings::class);
        $this->assertFalse(ReferralSettings::enabled(), 'The program is off by default.');
        $this->assertSame(5000, ReferralSettings::referrerRewardPaise());
        $this->assertSame(0, ReferralSettings::referredRewardPaise());

        $support = $this->makeStaff(AdminRole::SupportStaff);
        try {
            $settings->update($support, $this->settingValues());
            $this->fail('Staff without referral.manage must not change the settings.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $settings->update($this->accountsStaff, $this->settingValues(['enabled' => true, 'referrer_reward_paise' => 7500, 'share_message' => 'Join {brand}! {code}']));

        $this->assertTrue(ReferralSettings::enabled());
        $this->assertSame(7500, ReferralSettings::referrerRewardPaise());
        $this->assertSame('Join {brand}! {code}', ReferralSettings::shareMessageTemplate());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.referral_enabled')->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.referral_referrer_reward_paise_updated')->count());
        $this->assertSame(0, AdminAuditLog::query()->where('action', 'settings.referral_referred_reward_paise_updated')->count());

        $this->expectException(ValidationException::class);
        $settings->update($this->admin, $this->settingValues(['referrer_reward_paise' => -1]));
    }

    public function test_reject_only_works_on_pending_referrals_and_needs_a_reason_and_permission(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer, $friend, $friendProfile] = $this->referredPair('RF-J1');
        $referral = Referral::query()->sole();
        $service = app(ReferralService::class);

        try {
            $service->reject($this->makeStaff(AdminRole::SupportStaff), $referral, 'Fraud');
            $this->fail('Rejecting needs referral.manage.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        try {
            $service->reject($this->admin, $referral, 'x');
            $this->fail('A reason is required.');
        } catch (ValidationException) {
            $this->assertSame(ReferralStatus::Pending, $referral->fresh()->status);
        }

        $service->reject($this->admin, $referral, 'Same household');
        $this->assertSame(ReferralStatus::Rejected, $referral->fresh()->status);
        $this->assertSame('Same household', $referral->fresh()->rejected_reason);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'referral.rejected')->count());

        $this->deliver($this->placeOrder($friend, $friendProfile, 'rf-j1'));
        $this->assertSame(0, app(WalletService::class)->balancePaise($referrer), 'A rejected referral never pays.');

        $this->expectException(ValidationException::class);
        $service->reject($this->admin, $referral->fresh(), 'Again');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{enabled: bool, referrer_reward_paise: int, referred_reward_paise: int, min_first_order_paise: int, max_rewards_per_referrer: int, share_message: string}
     */
    private function settingValues(array $overrides = []): array
    {
        return array_replace([
            'enabled' => false,
            'referrer_reward_paise' => 5000,
            'referred_reward_paise' => 0,
            'min_first_order_paise' => 0,
            'max_rewards_per_referrer' => 0,
            'share_message' => '',
        ], $overrides);
    }
}
