<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Login as StorefrontLogin;
use App\Livewire\Storefront\Profile as StorefrontProfile;
use App\Models\Area;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerNote;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\User;
use App\Models\Wishlist;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontProfileStage1Test extends TestCase
{
    use RefreshDatabase;

    private ServiceArea $serviceArea;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $city = City::create([
            'name' => 'Bengaluru',
            'state' => 'Karnataka',
            'country_code' => 'IN',
            'is_active' => true,
        ]);
        $area = Area::create([
            'city_id' => $city->id,
            'name' => 'Indiranagar',
            'is_active' => true,
        ]);
        $this->serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'pincode' => '560038',
            'is_active' => true,
        ]);
    }

    public function test_authenticated_customer_sees_real_profile_identity_and_member_since(): void
    {
        [$user] = $this->createCustomer([
            'name' => 'Kavya Hegde',
            'email' => 'kavya.hegde@example.com',
            'mobile_number' => '+919845011122',
            'email_verified_at' => now(),
            'mobile_verified_at' => now(),
        ], [
            'created_at' => now()->setDate(2025, 4, 15),
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertOk()
            ->assertSee('Kavya Hegde')
            ->assertSee('KH')
            ->assertSee('+919845011122')
            ->assertSee('kavya.hegde@example.com')
            ->assertSee('Member since April 2025')
            ->assertSee('Verified');
    }

    public function test_customer_with_date_of_birth_sees_persisted_date(): void
    {
        [$user] = $this->createCustomer([], [
            'date_of_birth' => '1991-07-24',
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('24 July 1991');
    }

    public function test_customer_without_date_of_birth_sees_empty_state(): void
    {
        [$user] = $this->createCustomer([], [
            'date_of_birth' => null,
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSeeHtml('value="Not provided"');
    }

    public function test_summary_statistics_use_valid_customer_orders_and_payments_and_deduct_processed_refunds(): void
    {
        [$user, $profile] = $this->createCustomer();
        $address = $this->createAddress($profile, ['is_default' => true]);

        // 1. Delivered & completed order with paid non-sandbox payment (₹1,500) + processed refund (₹250) -> net ₹1,250
        $deliveredOrder = $this->createOrder($profile, $address, [
            'order_status' => OrderStatus::Completed,
            'delivery_status' => OrderDeliveryStatus::Delivered,
            'delivered_at' => now()->subDays(2),
            'completed_at' => now()->subDay(),
            'payable_amount_paise' => 150000,
        ]);
        $paidPayment = $this->createPayment($deliveredOrder, [
            'status' => OrderPaymentRecordStatus::Paid,
            'is_sandbox' => false,
            'captured_amount_paise' => 150000,
            'paid_at' => now()->subDays(2),
        ]);
        $this->createRefund($deliveredOrder, $paidPayment, [
            'status' => OrderRefundStatus::Processed,
            'is_sandbox' => false,
            'amount_paise' => 25000,
            'processed_at' => now()->subDay(),
        ]);

        // Non-processed refund (pending) and sandbox refund must NOT be deducted
        $this->createRefund($deliveredOrder, $paidPayment, [
            'status' => OrderRefundStatus::Pending,
            'is_sandbox' => false,
            'amount_paise' => 10000,
            'processed_at' => null,
        ]);
        $this->createRefund($deliveredOrder, $paidPayment, [
            'status' => OrderRefundStatus::Processed,
            'is_sandbox' => true,
            'amount_paise' => 10000,
            'processed_at' => now(),
        ]);

        // 2. Unpaid / failed / sandbox payments must NOT inflate spending
        $activeOrder = $this->createOrder($profile, $address, [
            'order_status' => OrderStatus::Placed,
            'delivery_status' => OrderDeliveryStatus::Unassigned,
        ]);
        $this->createPayment($activeOrder, [
            'status' => OrderPaymentRecordStatus::Failed,
            'is_sandbox' => false,
            'captured_amount_paise' => 99900,
            'paid_at' => null,
        ]);
        $this->createPayment($activeOrder, [
            'status' => OrderPaymentRecordStatus::Paid,
            'is_sandbox' => true,
            'captured_amount_paise' => 88800,
            'paid_at' => now(),
        ]);

        // 3. Cancelled order must NOT count as delivered
        $this->createOrder($profile, $address, [
            'order_status' => OrderStatus::Cancelled,
            'delivery_status' => OrderDeliveryStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('1 Fresh Dispatch Delivered')
            ->assertSee('₹1,250')
            ->assertSee('1 Active');
    }

    public function test_saved_address_count_and_default_address_are_displayed_and_inactive_excluded(): void
    {
        [$user, $profile] = $this->createCustomer();

        $this->createAddress($profile, [
            'address_type' => AddressType::Work,
            'address_label' => 'Studio Office',
            'recipient_name' => 'Meera Nair',
            'recipient_mobile' => '+919845022233',
            'address_line_1' => '42, 12th Main Road',
            'landmark' => 'Near Metro Pillar 64',
            'is_default' => true,
            'is_active' => true,
        ]);
        $this->createAddress($profile, [
            'address_type' => AddressType::Home,
            'address_line_1' => '18, 4th Cross',
            'is_default' => false,
            'is_active' => true,
        ]);
        $this->createAddress($profile, [
            'address_type' => AddressType::Other,
            'address_line_1' => 'Old Inactive Flat',
            'is_default' => false,
            'is_active' => false,
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('2 Locations')
            ->assertSee('Studio Office')
            ->assertSee('Meera Nair • +919845022233')
            ->assertSee('42, 12th Main Road')
            ->assertSee('Landmark: Near Metro Pillar 64')
            ->assertDontSee('Old Inactive Flat');
    }

    public function test_customer_without_address_sees_empty_state(): void
    {
        [$user] = $this->createCustomer();

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('0 Locations')
            ->assertSee('No delivery address yet')
            ->assertSee('Add Address');
    }

    public function test_wishlist_count_comes_from_authenticated_customers_wishlist(): void
    {
        [$user] = $this->createCustomer();
        [$otherUser] = $this->createCustomer();

        $category = Category::create([
            'name' => 'Leafy Greens',
            'slug' => 'leafy-greens',
            'is_active' => true,
        ]);
        $product1 = $this->createPublishableProduct($category, 'Desi Palak', 'desi-palak');
        $product2 = $this->createPublishableProduct($category, 'Red Amaranth', 'red-amaranth');
        $otherProduct = $this->createPublishableProduct($category, 'Ooty Carrot', 'ooty-carrot');

        Wishlist::create(['user_id' => $user->id, 'product_id' => $product1->id]);
        Wishlist::create(['user_id' => $user->id, 'product_id' => $product2->id]);
        Wishlist::create(['user_id' => $otherUser->id, 'product_id' => $otherProduct->id]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('2 Items');
    }

    public function test_customer_a_cannot_see_customer_b_information_or_internal_notes(): void
    {
        [$userA, $profileA] = $this->createCustomer([
            'name' => 'Asha Customer',
            'email' => 'asha@example.com',
            'mobile_number' => '+919845033344',
        ]);
        [$userB, $profileB] = $this->createCustomer([
            'name' => 'Bharath Customer',
            'email' => 'bharath@example.com',
            'mobile_number' => '+919845055566',
        ]);

        $addressB = $this->createAddress($profileB, [
            'recipient_name' => 'Bharath Recipient',
            'address_line_1' => 'Secret Villa 99',
            'is_default' => true,
        ]);
        $orderB = $this->createOrder($profileB, $addressB, [
            'order_status' => OrderStatus::Completed,
            'delivery_status' => OrderDeliveryStatus::Delivered,
            'delivered_at' => now(),
        ]);
        $this->createPayment($orderB, [
            'status' => OrderPaymentRecordStatus::Paid,
            'is_sandbox' => false,
            'captured_amount_paise' => 450000,
            'paid_at' => now(),
        ]);

        CustomerNote::create([
            'customer_profile_id' => $profileA->id,
            'note' => 'VIP internal staff note never expose',
            'visibility' => 'internal',
        ]);

        Livewire::actingAs($userA)
            ->test(StorefrontProfile::class)
            ->assertSee('Asha Customer')
            ->assertSee('₹0')
            ->assertDontSee('Bharath Customer')
            ->assertDontSee('bharath@example.com')
            ->assertDontSee('Secret Villa 99')
            ->assertDontSee('4,500')
            ->assertDontSee('VIP internal staff note never expose');
    }

    public function test_non_customer_authenticated_user_is_handled_safely_and_can_manage_devices(): void
    {
        config(['session.driver' => 'database']);

        $staff = User::factory()->create([
            'name' => 'Operations Staff',
            'email' => 'ops.staff@example.com',
            'account_status' => AccountStatus::Active,
        ]);
        $staff->assignRole(AdminRole::Admin->value);

        $this->actingAs($staff);
        DB::table('sessions')->insert([
            'id' => session()->getId(),
            'user_id' => $staff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->get(route('storefront.profile'))
            ->assertOk()
            ->assertSee('Operations Staff')
            ->assertSee('Manage Devices')
            ->assertDontSee('Primary Morning Dispatch Address');
    }

    public function test_hidden_sections_are_not_rendered_while_local_farm_spent_is_shown(): void
    {
        [$user] = $this->createCustomer();

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('Local Farm Spent')
            ->assertDontSee('Native Produce')
            ->assertDontSee('Your Direct Farmer Support')
            ->assertDontSee('Harvest Notifications');
    }

    public function test_edit_information_button_switches_to_edit_mode_with_persisted_values(): void
    {
        [$user] = $this->createCustomer([
            'name' => 'Raghavendra Rao',
            'email' => 'raghav@example.com',
            'mobile_number' => '+919845077788',
        ], [
            'date_of_birth' => '1989-11-05',
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->assertSee('Edit Information')
            ->assertSeeHtml('<svg')
            ->assertDontSee('Save Changes')
            ->call('startEditPersonal')
            ->assertSet('editingPersonal', true)
            ->assertSet('fullName', 'Raghavendra Rao')
            ->assertSet('dateOfBirth', '1989-11-05')
            ->assertSee('Cancel')
            ->assertSee('Save Changes')
            ->call('cancelEditPersonal')
            ->assertSet('editingPersonal', false)
            ->assertSee('Edit Information')
            ->assertSeeHtml('<svg');
    }

    public function test_customer_can_update_name_and_date_of_birth_and_clear_date_of_birth(): void
    {
        [$user, $profile] = $this->createCustomer([
            'name' => 'Initial Name',
        ], [
            'date_of_birth' => null,
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->call('startEditPersonal')
            ->set('fullName', 'Updated Farmer Patron')
            ->set('dateOfBirth', '1993-02-14')
            ->call('savePersonal')
            ->assertHasNoErrors()
            ->assertSet('editingPersonal', false)
            ->assertSee('Updated Farmer Patron')
            ->assertSee('14 February 1993')
            ->assertSee('Profile updated:');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Farmer Patron',
        ]);
        $this->assertDatabaseHas('customer_profiles', [
            'id' => $profile->id,
            'date_of_birth' => '1993-02-14',
        ]);

        Livewire::actingAs($user->fresh())
            ->test(StorefrontProfile::class)
            ->call('startEditPersonal')
            ->set('dateOfBirth', '')
            ->call('savePersonal')
            ->assertHasNoErrors()
            ->assertSet('editingPersonal', false)
            ->assertSeeHtml('value="Not provided"');

        $this->assertDatabaseHas('customer_profiles', [
            'id' => $profile->id,
            'date_of_birth' => null,
        ]);
    }

    public function test_future_date_of_birth_is_rejected_and_cancel_discards_changes(): void
    {
        [$user, $profile] = $this->createCustomer([
            'name' => 'Persisted Name',
        ], [
            'date_of_birth' => '1990-01-10',
        ]);

        $futureDate = now()->addDays(2)->format('Y-m-d');

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->call('startEditPersonal')
            ->set('fullName', 'Temp Unsaved Name')
            ->set('dateOfBirth', $futureDate)
            ->call('savePersonal')
            ->assertHasErrors(['dateOfBirth'])
            ->assertSet('editingPersonal', true)
            ->call('cancelEditPersonal')
            ->assertSet('editingPersonal', false)
            ->assertSet('fullName', 'Persisted Name')
            ->assertSet('dateOfBirth', '1990-01-10')
            ->assertSee('Persisted Name')
            ->assertSee('10 January 1990');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Persisted Name',
        ]);
        $this->assertDatabaseHas('customer_profiles', [
            'id' => $profile->id,
            'date_of_birth' => '1990-01-10',
        ]);
    }

    public function test_email_and_mobile_remain_read_only_in_edit_mode(): void
    {
        [$user] = $this->createCustomer([
            'name' => 'Original Name',
            'email' => 'locked.email@example.com',
            'mobile_number' => '+919845010101',
            'email_verified_at' => now(),
            'mobile_verified_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontProfile::class)
            ->call('startEditPersonal')
            ->assertSeeHtml('id="pf-mobile" type="tel" readonly')
            ->assertSeeHtml('id="pf-email" type="email" readonly')
            ->set('fullName', 'Updated Name Only')
            ->call('savePersonal')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-testid="email-verified-badge"')
            ->assertSeeHtml('data-testid="mobile-verified-badge"');

        $user->refresh();
        $this->assertSame('Updated Name Only', $user->name);
        $this->assertSame('locked.email@example.com', $user->email);
        $this->assertSame('+919845010101', $user->mobile_number);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->mobile_verified_at);
    }

    public function test_login_reset_password_icon_renders_and_survives_tab_switch(): void
    {
        Livewire::test(StorefrontLogin::class)
            ->assertSee('Reset Password')
            ->assertSeeHtml('<svg')
            ->call('switchTab', 'reset')
            ->assertSet('tab', 'reset')
            ->assertSee('Send Reset Instructions')
            ->assertSeeHtml('<svg');
    }

    public function test_profile_header_exposes_persisted_basket_count(): void
    {
        [$user] = $this->createCustomer();
        $category = Category::create([
            'name' => 'Root Veg',
            'slug' => 'root-veg',
            'is_active' => true,
        ]);
        $product = $this->createPublishableProduct($category, 'Ooty Carrot', 'ooty-carrot-cart');
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 3,
        ]);

        $this->actingAs($user)
            ->get(route('storefront.profile'))
            ->assertOk()
            ->assertSee('data-cart-count="3"', false);

        $this->actingAs($user)
            ->getJson(route('storefront.cart.status'))
            ->assertOk()
            ->assertJson(['count' => 3]);
    }

    /**
     * @param  array<string, mixed>  $userOverrides
     * @param  array<string, mixed>  $profileOverrides
     * @return array{0: User, 1: CustomerProfile}
     */
    private function createCustomer(array $userOverrides = [], array $profileOverrides = []): array
    {
        $this->sequence++;
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'mobile_number' => '+9198450'.str_pad((string) (10000 + $this->sequence), 5, '0', STR_PAD_LEFT),
            ...$userOverrides,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => 'NB-CUS-'.str_pad((string) $this->sequence, 6, '0', STR_PAD_LEFT),
            ...$profileOverrides,
        ]);

        if (isset($profileOverrides['created_at'])) {
            $profile->forceFill(['created_at' => $profileOverrides['created_at']])->saveQuietly();
        }

        return [$user->fresh(), $profile->fresh()];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAddress(CustomerProfile $profile, array $overrides = []): CustomerAddress
    {
        return CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home->value,
            'recipient_name' => $profile->user->name,
            'recipient_mobile' => $profile->user->mobile_number ?? '+919845012345',
            'address_line_1' => '100 Feet Road',
            'city_id' => $this->serviceArea->city_id,
            'area_id' => $this->serviceArea->area_id,
            'service_area_id' => $this->serviceArea->id,
            'city' => 'Bengaluru',
            'area' => 'Indiranagar',
            'pincode' => '560038',
            'is_default' => false,
            'is_active' => true,
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOrder(CustomerProfile $profile, CustomerAddress $address, array $overrides = []): Order
    {
        $this->sequence++;

        return Order::create([
            'order_code' => 'NB-ORD-'.str_pad((string) $this->sequence, 6, '0', STR_PAD_LEFT),
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $this->serviceArea->id,
            'delivery_address_snapshot' => ['city' => 'Bengaluru', 'pincode' => '560038'],
            'order_status' => OrderStatus::Placed,
            'subtotal_paise' => 150000,
            'discount_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 150000,
            'currency' => 'INR',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createPayment(Order $order, array $overrides = []): OrderPayment
    {
        $this->sequence++;

        return OrderPayment::create([
            'payment_reference' => 'PAY-'.$this->sequence,
            'order_id' => $order->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 150000,
            'captured_amount_paise' => 150000,
            'idempotency_key' => 'idem-pay-'.$this->sequence,
            'payload_hash' => hash('sha256', 'pay-'.$this->sequence),
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRefund(Order $order, OrderPayment $payment, array $overrides = []): OrderRefund
    {
        $this->sequence++;

        return OrderRefund::create([
            'refund_reference' => 'REF-'.$this->sequence,
            'order_id' => $order->id,
            'order_payment_id' => $payment->id,
            'status' => OrderRefundStatus::Processed,
            'amount_paise' => 10000,
            'reason' => 'Test refund',
            'trigger_type' => 'manual',
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'idempotency_key' => 'idem-ref-'.$this->sequence,
            'payload_hash' => hash('sha256', 'ref-'.$this->sequence),
            ...$overrides,
        ]);
    }

    private function createPublishableProduct(Category $category, string $name, string $slug): Product
    {
        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => strtoupper($slug),
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'unit_quantity' => 1,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5000,
            'is_active' => true,
        ]);
    }
}
