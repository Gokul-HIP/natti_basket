<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\ReferralStatus;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Admin\Referrals\Index as AdminReferralsIndex;
use App\Livewire\Storefront\Checkout as StorefrontCheckout;
use App\Livewire\Webview\Checkout as WebviewCheckout;
use App\Models\AdminAuditLog;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Referral;
use App\Models\User;
use App\Services\CartService;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\BuildsReferralScenarios;
use Tests\TestCase;

/**
 * Referral screens: the customer Refer & Earn page, /w/refer, the checkout code box, the admin Referrals page,
 * the customer panel and the order notice. Also checks that another customer's data never leaks.
 */
class ReferralPagesTest extends TestCase
{
    use BuildsReferralScenarios;
    use RefreshDatabase;

    /** Query ceilings for the new pages; they must not grow with the number of referrals. */
    private const CUSTOMER_PAGE_QUERY_CEILING = 45;

    private const ADMIN_PAGE_QUERY_CEILING = 45;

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

    // ------------------------------------------------------------------ customer page

    public function test_refer_and_earn_page_does_not_exist_while_the_program_is_off(): void
    {
        [$user] = $this->makeCustomer('RP-1');

        $this->actingAs($user)->get(route('storefront.referral'))->assertNotFound();
        $this->actingAs($user)->get(route('storefront.profile'))->assertOk()->assertDontSee('nav-referral', false);
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->configure();

        $this->get(route('storefront.referral'))->assertRedirect();
    }

    public function test_page_shows_code_links_stats_and_only_masked_names(): void
    {
        config(['app.url' => 'https://shop.example.test']);
        $this->configure(referrer: 5000, friend: 2000);
        [$referrer] = $this->makeCustomer('RP-2');
        $code = app(ReferralService::class)->codeFor($referrer)->code;
        $friend = User::factory()->create(['name' => 'Priya Sharma', 'email' => 'priya.private@example.test', 'mobile_number' => '+919876545645']);
        $stranger = User::factory()->create(['name' => 'Hidden Stranger', 'mobile_number' => '+919000011111']);
        $otherReferrer = User::factory()->create();

        Referral::factory()->rewarded(5000, 2000)->create(['referrer_id' => $referrer->id, 'referred_user_id' => $friend->id, 'code_used' => $code]);
        Referral::factory()->create(['referrer_id' => $otherReferrer->id, 'referred_user_id' => $stranger->id]);

        $response = $this->actingAs($referrer)->get(route('storefront.referral'))
            ->assertOk()
            ->assertSee($code)
            ->assertSee('https://shop.example.test/r/'.$code)
            ->assertSee('Share on WhatsApp')
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee('Priya ••45')
            ->assertSee('Rewarded')
            ->assertSee('How it works');

        $response->assertDontSee('Sharma')
            ->assertDontSee('priya.private')
            ->assertDontSee('9876545645')
            ->assertDontSee('Hidden')
            ->assertDontSee('9000011111');

        $this->assertSame($code, app(ReferralService::class)->codeFor($referrer->fresh())->code, 'Opening the page twice never regenerates the code.');
    }

    public function test_share_message_uses_live_rewards_only_when_greater_than_zero_and_the_admin_template(): void
    {
        config(['app.url' => 'https://shop.example.test']);
        [$referrer] = $this->makeCustomer('RP-3');
        $service = app(ReferralService::class);
        $code = $service->codeFor($referrer);

        $this->configure(friend: 0);
        $plain = $service->shareMessageFor($code);
        $this->assertStringContainsString($code->code, $plain);
        $this->assertStringContainsString('https://shop.example.test/r/'.$code->code, $plain);
        $this->assertStringNotContainsString('₹', $plain);

        $this->configure(friend: 25000);
        $this->assertStringContainsString('₹250', $service->shareMessageFor($code));

        $this->app->make(ReferralSettings::class)->update($this->admin, [
            'enabled' => true, 'referrer_reward_paise' => 5000, 'referred_reward_paise' => 25000,
            'min_first_order_paise' => 0, 'max_rewards_per_referrer' => 0, 'share_message' => 'Hi from {brand}: {code} for {reward}',
        ]);
        $custom = $service->shareMessageFor($code);
        $this->assertStringContainsString('for ₹250', $custom);
        $this->assertStringContainsString($code->code, $custom);
        $this->assertStringEndsWith('https://shop.example.test/r/'.$code->code, $custom, 'The link is appended when the template leaves it out.');
        $this->assertStringContainsString(rawurlencode('Hi from'), $service->whatsappShareUrl($code));
    }

    public function test_profile_page_links_to_refer_and_earn_when_enabled(): void
    {
        $this->configure();
        [$user] = $this->makeCustomer('RP-4');

        $this->actingAs($user)->get(route('storefront.profile'))->assertOk()->assertSee('nav-referral', false);
    }

    public function test_refer_and_earn_page_stays_within_the_query_ceiling_regardless_of_list_size(): void
    {
        $this->configure();
        [$referrer] = $this->makeCustomer('RP-5');

        $this->seedReferrals($referrer, 3);
        $this->actingAs($referrer)->get(route('storefront.referral'))->assertOk();
        $small = $this->countQueries(fn () => $this->actingAs($referrer)->get(route('storefront.referral'))->assertOk());

        $this->seedReferrals($referrer, 12);
        $large = $this->countQueries(fn () => $this->actingAs($referrer)->get(route('storefront.referral'))->assertOk());

        $this->assertLessThanOrEqual(self::CUSTOMER_PAGE_QUERY_CEILING, $large, 'Refer & Earn page queries.');
        $this->assertLessThanOrEqual($small + 1, $large, 'No per-referral queries.');
    }

    // ------------------------------------------------------------------ webview

    public function test_webview_refer_page_is_read_only_owner_only_and_hidden_when_off(): void
    {
        [$owner] = $this->makeCustomer('RP-6');
        [$other] = $this->makeCustomer('RP-7');
        $service = app(ReferralService::class);

        $this->actingAs($owner, 'webview')->get('/w/refer')->assertNotFound();

        $this->configure();
        $ownerCode = $service->codeFor($owner)->code;
        $otherCode = $service->codeFor($other)->code;

        $this->actingAs($owner, 'webview')->get('/w/refer')
            ->assertOk()
            ->assertSee($ownerCode)
            ->assertSee('Share on WhatsApp')
            ->assertSee('webview/css/referral.css', false)
            ->assertSee('webview/js/referral.js', false)
            ->assertSee('data-testid="webview-refer-shop-link"', false)
            ->assertSee('data-testid="webview-refer-wallet-link"', false)
            ->assertSee('Friends joined')
            ->assertDontSee($otherCode);

        $this->actingAs($other, 'webview')->get('/w/refer')->assertOk()->assertSee($otherCode)->assertDontSee($ownerCode);

        $this->actingAs($owner, 'webview')->get('/w/wallet')->assertOk()->assertSee('wallet-refer-link', false);
    }

    public function test_webview_refer_page_needs_a_webview_session(): void
    {
        $this->configure();

        $this->assertFalse($this->get('/w/refer')->isSuccessful());
    }

    public function test_webview_wallet_has_no_refer_link_while_the_program_is_off(): void
    {
        [$owner] = $this->makeCustomer('RP-8');

        $this->actingAs($owner, 'webview')->get('/w/wallet')->assertOk()->assertDontSee('wallet-refer-link', false);
    }

    // ------------------------------------------------------------------ checkout box

    public function test_storefront_checkout_applies_a_code_shows_the_banner_and_friendly_errors(): void
    {
        $this->configure(referrer: 5000, friend: 3000);
        [$referrer] = $this->makeCustomer('RP-9');
        [$friend, $friendProfile] = $this->makeCustomer('RP-10');
        $this->fillCart($friend, $friendProfile);
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        Livewire::actingAs($friend)->test(StorefrontCheckout::class)
            ->assertSee('Have a referral code?')
            ->set('referralCodeInput', 'NB-REF-ZZZZZZ')
            ->call('applyReferralCode')
            ->assertSee("That referral code doesn't look right. Check it and try again.")
            ->set('referralCodeInput', $code)
            ->call('applyReferralCode')
            ->assertDontSee('Have a referral code?')
            ->assertSee('Referral applied')
            ->assertSee("you'll get ₹30 in your wallet after your first delivery", false);

        $this->assertSame(ReferralStatus::Pending, Referral::query()->sole()->status);

        [$third, $thirdProfile] = $this->makeCustomer('RP-11');
        $this->fillCart($third, $thirdProfile);
        Livewire::actingAs($third)->test(StorefrontCheckout::class)
            ->set('referralCodeInput', app(ReferralService::class)->codeFor($third)->code)
            ->call('applyReferralCode')
            ->assertSee("You can't use your own referral code.");
    }

    public function test_checkout_hides_the_box_when_off_and_for_customers_who_already_ordered(): void
    {
        [$user, $profile] = $this->makeCustomer('RP-12');
        $this->fillCart($user, $profile);

        Livewire::actingAs($user)->test(StorefrontCheckout::class)->assertDontSee('Have a referral code?');

        $this->configure();
        Livewire::actingAs($user)->test(StorefrontCheckout::class)->assertSee('Have a referral code?');

        $this->placeOrder($user, $profile, 'rp-12');
        $this->fillCart($user, $profile);

        Livewire::actingAs($user)->test(StorefrontCheckout::class)->assertDontSee('Have a referral code?');
    }

    public function test_banner_names_no_reward_when_the_friend_reward_is_zero(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer] = $this->makeCustomer('RP-13');
        [$friend, $friendProfile] = $this->makeCustomer('RP-14');
        $this->fillCart($friend, $friendProfile);
        app(ReferralService::class)->attach($friend, app(ReferralService::class)->codeFor($referrer)->code);

        Livewire::actingAs($friend)->test(StorefrontCheckout::class)
            ->assertSee('Referral applied')
            ->assertDontSee('in your wallet after your first delivery');
        $this->assertNull(app(ReferralService::class)->confirmationNoticeFor($friend));

        $this->configure(referrer: 5000, friend: 3000);
        $this->assertStringContainsString('₹30 in your wallet after your first delivery', (string) app(ReferralService::class)->confirmationNoticeFor($friend));
    }

    public function test_webview_checkout_lets_a_whatsapp_customer_apply_a_code(): void
    {
        $this->configure(referrer: 5000, friend: 1000);
        [$referrer] = $this->makeCustomer('RP-15');
        [$friend, $friendProfile] = $this->makeCustomer('RP-16');
        $this->fillCart($friend, $friendProfile);
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        Livewire::actingAs($friend, 'webview')->test(WebviewCheckout::class)
            ->assertSee('Have a referral code?')
            ->set('referralCodeInput', $code)
            ->call('applyReferralCode')
            ->assertSee('Referral applied')
            ->assertSee('₹10 in your wallet after your first delivery');

        $this->assertSame($referrer->id, Referral::query()->sole()->referrer_id);
    }

    // ------------------------------------------------------------------ admin

    public function test_admin_page_is_limited_to_staff_with_the_permission(): void
    {
        $this->actingAs($this->makeStaff(AdminRole::SupportStaff))->get(route('admin.referrals.index'))->assertForbidden();
        $this->actingAs($this->accountsStaff)->get(route('admin.referrals.index'))->assertOk()->assertSee('Referral Settings');
        $this->actingAs($this->admin)->get(route('admin.referrals.index'))->assertOk();
    }

    public function test_settings_open_in_a_popup_from_a_header_button_for_managers_only(): void
    {
        $this->configure(referrer: 5000, friend: 0);

        Livewire::actingAs($this->accountsStaff)->test(AdminReferralsIndex::class)
            ->assertSeeHtml('data-testid="referral-settings-button"')
            ->assertSeeHtml("=== 'referral-settings-modal'")
            ->assertSee('Referral program: On · Referrer ₹50 · Friend ₹0')
            ->set('referrerRewardRupees', '999')
            ->call('openSettings')
            ->assertDispatched('open-modal', 'referral-settings-modal')
            ->assertSet('referrerRewardRupees', '50');

        $viewer = $this->makeStaff(AdminRole::SupportStaff);
        $viewer->givePermissionTo('referral.view');

        Livewire::actingAs($viewer)->test(AdminReferralsIndex::class)
            ->assertOk()
            ->assertSee('Referral program: On · Referrer ₹50 · Friend ₹0')
            ->assertDontSeeHtml('data-testid="referral-settings-button"')
            ->assertDontSeeHtml('referral-settings-modal');

        Livewire::actingAs($viewer)->test(AdminReferralsIndex::class)->call('openSettings')->assertForbidden();
        Livewire::actingAs($viewer)->test(AdminReferralsIndex::class)->call('saveSettings')->assertForbidden();
        $this->assertSame(5000, ReferralSettings::referrerRewardPaise());
    }

    public function test_saving_settings_closes_the_popup_and_a_validation_error_keeps_it_open(): void
    {
        $this->configure();

        Livewire::actingAs($this->accountsStaff)->test(AdminReferralsIndex::class)
            ->call('openSettings')
            ->set('referrerRewardRupees', '-5')
            ->call('saveSettings')
            ->assertHasErrors(['referrerRewardRupees'])
            ->assertNotDispatched('close-modal')
            ->set('referrerRewardRupees', '60')
            ->call('saveSettings')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', 'referral-settings-modal')
            ->assertDispatched('naati-toast')
            ->assertSee('Referrer ₹60');

        $this->assertSame(6000, ReferralSettings::referrerRewardPaise());
    }

    public function test_share_link_is_built_from_app_url_whatever_the_request_host(): void
    {
        [$referrer] = $this->makeCustomer('RP-URL');
        $this->configure();
        $service = app(ReferralService::class);
        $code = $service->codeFor($referrer);

        config(['app.url' => 'https://shop.example.test']);
        $this->assertSame('https://shop.example.test/r/'.$code->code, $service->linkFor($code));

        config(['app.url' => 'https://shop.example.test/']);
        $this->assertSame('https://shop.example.test/r/'.$code->code, $service->linkFor($code), 'A trailing slash never doubles up.');

        $this->actingAs($referrer)->get('http://other-host.test'.route('storefront.referral', [], false))
            ->assertOk()
            ->assertSee('https://shop.example.test/r/'.$code->code)
            ->assertDontSee('other-host.test/r/');

        config(['app.url' => '']);
        $this->assertStringEndsWith('/r/'.$code->code, $service->linkFor($code), 'An empty APP_URL falls back to the request host.');
        $this->get('http://other-host.test/r/'.$code->code)->assertRedirect();
    }

    public function test_admin_saves_settings_with_an_audit_trail(): void
    {
        Livewire::actingAs($this->accountsStaff)->test(AdminReferralsIndex::class)
            ->set('referralEnabled', true)
            ->set('referrerRewardRupees', '75')
            ->set('referredRewardRupees', '25.50')
            ->set('minFirstOrderRupees', '200')
            ->set('maxRewardsPerReferrer', '3')
            ->set('shareMessage', 'Hello {code} {link}')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertTrue(ReferralSettings::enabled());
        $this->assertSame(7500, ReferralSettings::referrerRewardPaise());
        $this->assertSame(2550, ReferralSettings::referredRewardPaise());
        $this->assertSame(20000, ReferralSettings::minimumFirstOrderPaise());
        $this->assertSame(3, ReferralSettings::maxRewardsPerReferrer());
        $this->assertSame('Hello {code} {link}', ReferralSettings::shareMessageTemplate());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.referral_enabled')->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.referral_max_rewards_per_referrer_updated')->count());

        Livewire::actingAs($this->accountsStaff)->test(AdminReferralsIndex::class)
            ->set('referrerRewardRupees', '-5')
            ->call('saveSettings')
            ->assertHasErrors(['referrerRewardRupees']);
        $this->assertSame(7500, ReferralSettings::referrerRewardPaise());
    }

    public function test_admin_table_filters_searches_shows_totals_and_rejects_a_pending_referral(): void
    {
        $this->configure();
        $referrer = User::factory()->create(['name' => 'Asha Referrer']);
        $pendingFriend = User::factory()->create(['name' => 'Pending Pal']);
        $rewardedFriend = User::factory()->create(['name' => 'Rewarded Pal']);
        $pending = Referral::factory()->create(['referrer_id' => $referrer->id, 'referred_user_id' => $pendingFriend->id]);
        Referral::factory()->rewarded(5000, 0)->create(['referrer_id' => $referrer->id, 'referred_user_id' => $rewardedFriend->id]);

        $component = Livewire::actingAs($this->admin)->test(AdminReferralsIndex::class)
            ->assertSee('Pending Pal')
            ->assertSee('Rewarded Pal')
            ->set('statusFilter', ReferralStatus::Pending->value)
            ->assertSee('Pending Pal')
            ->assertDontSee('Rewarded Pal')
            ->set('statusFilter', 'all')
            ->set('search', 'Rewarded')
            ->assertSee('Rewarded Pal')
            ->assertDontSee('Pending Pal')
            ->set('search', '');

        $component->call('startReject', $pending->id)
            ->set('rejectReason', '')
            ->call('confirmReject')
            ->assertHasErrors(['rejectReason'])
            ->set('rejectReason', 'Same household')
            ->call('confirmReject')
            ->assertHasNoErrors();

        $this->assertSame(ReferralStatus::Rejected, $pending->fresh()->status);
        $this->assertSame('Same household', $pending->fresh()->rejected_reason);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'referral.rejected')->count());

        $component->assertSee('Same household');
    }

    public function test_admin_cannot_reject_a_rewarded_referral(): void
    {
        $this->configure();
        $rewarded = Referral::factory()->rewarded()->create();

        Livewire::actingAs($this->admin)->test(AdminReferralsIndex::class)
            ->call('startReject', $rewarded->id)
            ->set('rejectReason', 'Too late')
            ->call('confirmReject')
            ->assertHasErrors(['rejectReason']);

        $this->assertSame(ReferralStatus::Rewarded, $rewarded->fresh()->status);
    }

    public function test_admin_page_stays_within_the_query_ceiling_regardless_of_row_count(): void
    {
        $this->configure();
        $referrer = User::factory()->create();

        $this->seedReferrals($referrer, 3);
        Livewire::actingAs($this->admin)->test(AdminReferralsIndex::class)->assertOk();
        $small = $this->countQueries(fn () => Livewire::actingAs($this->admin)->test(AdminReferralsIndex::class)->assertOk());

        $this->seedReferrals($referrer, 12);
        $large = $this->countQueries(fn () => Livewire::actingAs($this->admin)->test(AdminReferralsIndex::class)->assertOk());

        $this->assertLessThanOrEqual(self::ADMIN_PAGE_QUERY_CEILING, $large, 'Admin Referrals page queries.');
        $this->assertLessThanOrEqual($small + 1, $large, 'No per-row queries.');
    }

    public function test_admin_customer_panel_and_order_notice(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer, $referrerProfile] = $this->makeCustomer('RP-17');
        [$friend, $friendProfile] = $this->makeCustomer('RP-18');
        $code = app(ReferralService::class)->codeFor($referrer)->code;
        app(ReferralService::class)->attach($friend, $code);
        $order = $this->placeOrder($friend, $friendProfile, 'rp-18');

        Livewire::actingAs($this->admin)->test(AdminOrderShow::class, ['order' => $order])
            ->assertSee('First order of a referred customer')
            ->assertSee('referral reward pending');

        $this->deliver($order);

        Livewire::actingAs($this->admin)->test(AdminOrderShow::class, ['order' => $order->fresh()])
            ->assertSee('referral reward paid');

        Livewire::actingAs($this->admin)->test(AdminCustomerShow::class, ['customer' => $referrerProfile])
            ->call('setTab', 'referral')
            ->assertSee($code)
            ->assertSee($friend->name)
            ->assertSee('₹50.00');

        Livewire::actingAs($this->admin)->test(AdminCustomerShow::class, ['customer' => $friendProfile])
            ->call('setTab', 'referral')
            ->assertSee('Referred by')
            ->assertSee($referrer->name);
    }

    public function test_wallet_pages_describe_referral_rows_without_internal_details(): void
    {
        $this->configure(referrer: 5000, friend: 0);
        [$referrer] = $this->makeCustomer('RP-19');
        [$friend, $friendProfile] = $this->makeCustomer('RP-20');
        app(ReferralService::class)->attach($friend, app(ReferralService::class)->codeFor($referrer)->code);
        $order = $this->placeOrder($friend, $friendProfile, 'rp-20');
        $this->deliver($order);

        $firstName = ReferralService::firstName($friend);
        $this->actingAs($referrer)->get(route('storefront.wallet'))
            ->assertOk()
            ->assertSee('Referral reward')
            ->assertSee("Referral reward — {$firstName} joined and got their first delivery")
            ->assertDontSee($order->order_code)
            ->assertDontSee(substr((string) $friend->mobile_number, -10));
        $this->actingAs($referrer, 'webview')->get('/w/wallet')->assertOk()->assertSee('Referral reward');
        // actingAs() on the webview guard also makes it the default guard; staff permission checks need "web" back.
        $this->app['auth']->shouldUse('web');

        $this->refundAndApprove($order->fresh(), self::PRICE_PAISE, 'rp-20-refund');
        $this->actingAs($referrer)->get(route('storefront.wallet'))
            ->assertSee('Referral reversal')
            ->assertSee("Referral reward reversed — friend's order {$order->order_code} was refunded");
    }

    // ------------------------------------------------------------------ files

    public function test_referral_script_copies_are_identical(): void
    {
        $source = file_get_contents(resource_path('storefront/js/pages/referral.js'));

        $this->assertNotFalse($source);
        $this->assertSame($source, file_get_contents(public_path('storefront/js/pages/referral.js')));
        $this->assertSame($source, file_get_contents(public_path('webview/js/referral.js')));

        $cssSource = file_get_contents(resource_path('storefront/css/referral.css'));
        $this->assertNotFalse($cssSource);
        $this->assertSame($cssSource, file_get_contents(public_path('storefront/css/referral.css')));
        $this->assertSame($cssSource, file_get_contents(public_path('webview/css/referral.css')));
    }

    public function test_referral_hub_hero_copy_attributes_native_share_and_empty_state(): void
    {
        config(['app.url' => 'https://shop.example.test']);
        $this->configure(referrer: 5000, friend: 2000);
        [$user] = $this->makeCustomer('UI4-HERO');
        $code = app(ReferralService::class)->codeFor($user)->code;
        $link = 'https://shop.example.test/r/'.$code;

        // Friend reward > 0: shown in hero & step 2; copy & native share attributes present; empty state shown
        $this->actingAs($user)
            ->get(route('storefront.referral'))
            ->assertOk()
            ->assertSee('storefront/css/referral.css', false)
            ->assertSee('storefront/js/pages/referral.js', false)
            ->assertSee('Give friends fresh produce, earn ₹50')
            ->assertSee('They get ₹20 too on their first order.')
            ->assertSee('data-testid="referral-hero-friend-reward"', false)
            ->assertSee('data-referral-copy="'.$code.'"', false)
            ->assertSee('data-referral-copy="'.$link.'"', false)
            ->assertSee('title="'.$link.'"', false)
            ->assertSee('data-referral-native-share', false)
            ->assertSee('data-share-url="'.$link.'"', false)
            ->assertSee('data-testid="referral-empty"', false)
            ->assertSee('No friends yet — share your code to get started')
            ->assertSee('data-testid="referral-view-wallet"', false);

        // Friend reward = 0: friend-reward line hidden on both storefront and webview
        $this->configure(referrer: 5000, friend: 0);

        $this->actingAs($user)
            ->get(route('storefront.referral'))
            ->assertOk()
            ->assertSee('Give friends fresh produce, earn ₹50')
            ->assertDontSee('data-testid="referral-hero-friend-reward"', false);

        $this->actingAs($user, 'webview')
            ->get(route('whatsapp.webview.refer'))
            ->assertOk()
            ->assertSee('Give friends fresh produce, earn ₹50')
            ->assertDontSee('data-testid="referral-hero-friend-reward"', false);
    }

    public function test_referral_hub_status_chips_reversed_strikethrough_and_dynamic_terms(): void
    {
        $this->app->make(ReferralSettings::class)->update($this->admin, [
            'enabled' => true,
            'referrer_reward_paise' => 5000,
            'referred_reward_paise' => 1500,
            'min_first_order_paise' => 49900,
            'max_rewards_per_referrer' => 5,
            'share_message' => '',
        ]);

        [$referrer] = $this->makeCustomer('UI4-STATUS');
        $code = app(ReferralService::class)->codeFor($referrer)->code;

        $fPending = User::factory()->create(['name' => 'Asha Rao', 'mobile_number' => '+919876540001']);
        $fQualified = User::factory()->create(['name' => 'Bala Nair', 'mobile_number' => '+919876540002']);
        $fRewarded = User::factory()->create(['name' => 'Chitra Sen', 'mobile_number' => '+919876540003']);
        $fReversed = User::factory()->create(['name' => 'Deepak Verma', 'mobile_number' => '+919876540004']);

        Referral::factory()->create(['referrer_id' => $referrer->id, 'referred_user_id' => $fPending->id, 'code_used' => $code, 'status' => ReferralStatus::Pending]);
        Referral::factory()->create(['referrer_id' => $referrer->id, 'referred_user_id' => $fQualified->id, 'code_used' => $code, 'status' => ReferralStatus::Qualified, 'referrer_reward_paise' => 5000]);
        Referral::factory()->rewarded(5000, 1500)->create(['referrer_id' => $referrer->id, 'referred_user_id' => $fRewarded->id, 'code_used' => $code]);
        Referral::factory()->create(['referrer_id' => $referrer->id, 'referred_user_id' => $fReversed->id, 'code_used' => $code, 'status' => ReferralStatus::Reversed, 'referrer_reward_paise' => 5000]);

        $response = $this->actingAs($referrer)
            ->get(route('storefront.referral'))
            ->assertOk()
            ->assertSee('Waiting for first delivery')
            ->assertSee('Qualified')
            ->assertSee('Rewarded')
            ->assertSee('Reversed')
            ->assertSee('referral-row__amount--reversed', false)
            ->assertSee('Asha ••01')
            ->assertSee('Deepak ••04')
            ->assertSee('data-testid="referral-term-min-order"', false)
            ->assertSee('₹499')
            ->assertSee('data-testid="referral-term-cap"', false)
            ->assertSee('5 referral rewards');

        $response->assertDontSee('Rao')
            ->assertDontSee('Verma')
            ->assertDontSee('9876540001')
            ->assertDontSee('9876540004');

        // When min_first_order_paise = 0 and max_rewards_per_referrer = 0, those term lines disappear
        $this->configure(referrer: 5000, friend: 1500);

        $this->actingAs($referrer)
            ->get(route('storefront.referral'))
            ->assertOk()
            ->assertDontSee('data-testid="referral-term-min-order"', false)
            ->assertDontSee('data-testid="referral-term-cap"', false);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A one-item cart and a delivery address, so the checkout page renders its order summary.
     */
    private function fillCart(User $user, CustomerProfile $profile): void
    {
        [$product, $package] = $this->product();
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        if (CustomerAddress::query()->where('customer_profile_id', $profile->id)->doesntExist()) {
            $this->makeAddress($profile, $this->makeServiceArea());
        }
    }

    private function seedReferrals(User $referrer, int $total): void
    {
        $existing = Referral::query()->where('referrer_id', $referrer->id)->count();

        for ($i = $existing; $i < $total; $i++) {
            $friend = User::factory()->create();
            Referral::factory()->create(['referrer_id' => $referrer->id, 'referred_user_id' => $friend->id]);
        }
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private function countQueries(callable $callback): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $callback();

        return $count;
    }
}
