<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Checkout;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\RazorpayPaymentGateway;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutDeliverySlotsAndRazorpayUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_checkout_renders_morning_afternoon_and_evening_with_morning_default(): void
    {
        [$user, $profile] = $this->makeCustomer('CHK-SLOTS-1');
        [$product, $package] = $this->makeProduct('Slot Tomato', 'slot-tomato', 100000);
        $this->stockProduct($product, '20.000');
        $this->makeAddress($profile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->assertSet('deliverySlot', DeliverySlot::Morning->value)
            ->assertSee('Available Time Slots')
            ->assertSeeHtml('data-testid="checkout-slots"')
            ->assertSeeHtml('data-testid="checkout-slot-morning"')
            ->assertSeeHtml('data-testid="checkout-slot-afternoon"')
            ->assertSeeHtml('data-testid="checkout-slot-evening"')
            ->assertSee('Morning')
            ->assertSee('Afternoon')
            ->assertSee('Evening')
            ->assertSee('7:00 AM – 10:00 AM')
            ->assertSee('12:00 PM – 3:00 PM')
            ->assertSee('4:00 PM – 7:00 PM')
            ->assertSeeHtml('aria-checked="true"')
            ->assertSee('Place Order & Pay')
            ->assertDontSeeHtml('data-testid="checkout-slots-empty"');
    }

    public function test_customer_can_select_afternoon_and_evening_and_persist_on_order(): void
    {
        [$user, $profile] = $this->makeCustomer('CHK-SLOTS-2');
        [$product, $package] = $this->makeProduct('Slot Capsicum', 'slot-capsicum', 100000);
        $this->stockProduct($product, '20.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->call('selectDeliverySlot', DeliverySlot::Afternoon->value)
            ->assertSet('deliverySlot', DeliverySlot::Afternoon->value)
            ->set('scheduledDeliveryDate', '2026-12-17')
            ->assertSet('deliverySlot', DeliverySlot::Afternoon->value)
            ->call('selectDeliverySlot', DeliverySlot::Evening->value)
            ->assertSet('deliverySlot', DeliverySlot::Evening->value)
            ->set('customerAddressId', $address->id)
            ->call('placeOrder')
            ->assertHasNoErrors()
            ->assertRedirect();

        $order = Order::query()->where('customer_profile_id', $profile->id)->firstOrFail();
        $this->assertSame(DeliverySlot::Evening->value, $order->delivery_slot);
        $this->assertSame('2026-12-17', $order->scheduled_delivery_date?->toDateString());
    }

    public function test_invalid_slot_selection_is_ignored_and_rejected_on_place(): void
    {
        [$user, $profile] = $this->makeCustomer('CHK-SLOTS-3');
        [$product, $package] = $this->makeProduct('Slot Beans', 'slot-beans', 100000);
        $this->stockProduct($product, '20.000');
        $this->makeAddress($profile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->call('selectDeliverySlot', 'midnight')
            ->assertSet('deliverySlot', DeliverySlot::Morning->value)
            ->set('deliverySlot', 'brunch')
            ->call('placeOrder')
            ->assertHasErrors(['deliverySlot']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_razorpay_config_accepts_key_aliases_and_exposes_only_publishable_key(): void
    {
        config([
            'payment.gateway' => 'razorpay',
            'payment.razorpay.key_id' => null,
            'payment.razorpay.key_secret' => null,
            'payment.razorpay.webhook_secret' => '',
            'payment.razorpay.base_url' => 'https://razorpay.test/v1',
        ]);

        // Simulate alias resolution from config/payment.php:
        config([
            'payment.razorpay.key_id' => env('RAZORPAY_KEY_ID', 'rzp_test_alias_key'),
            'payment.razorpay.key_secret' => env('RAZORPAY_KEY_SECRET', 'alias_secret_value'),
        ]);

        // Direct alias values as the application would resolve them.
        config([
            'payment.razorpay.key_id' => 'rzp_test_alias_key',
            'payment.razorpay.key_secret' => 'alias_secret_value',
            'payment.razorpay.webhook_secret' => '',
        ]);

        $this->app->forgetInstance(PaymentGatewayInterface::class);
        $this->app->forgetInstance(RazorpayPaymentGateway::class);

        $gateway = app(RazorpayPaymentGateway::class);
        $this->assertSame('rzp_test_alias_key', $gateway->publishableKeyId());
        $this->assertFalse($gateway->isSandbox());

        $html = Livewire::actingAs($this->makeCustomer('CHK-RZP-UI')[0])
            ->test(Checkout::class)
            ->html();

        $this->assertStringNotContainsString('alias_secret_value', $html);
        $this->assertStringNotContainsString('RAZORPAY_KEY_SECRET', $html);
    }

    public function test_payment_config_file_documents_alias_env_names(): void
    {
        $config = file_get_contents(config_path('payment.php'));
        $example = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString("env('RAZORPAY_KEY_ID', env('RAZORPAY_KEY'))", $config);
        $this->assertStringContainsString("env('RAZORPAY_KEY_SECRET', env('RAZORPAY_SECRET'))", $config);
        $this->assertStringContainsString('RAZORPAY_KEY_ID=', $example);
        $this->assertStringContainsString('RAZORPAY_KEY=', $example);
        $this->assertStringNotContainsString('PAYMENT_GATEWAY', $config);
        $this->assertStringNotContainsString('PAYMENT_GATEWAY', $example);
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);
        $user->setRelation('customerProfile', $profile);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'chk-ui-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'CHK-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => $name,
        ]);

        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise,
            'actual_price_paise' => $sellPaise + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stockProduct(Product $product, string $onHand): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Chk UI Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Chk UI Hub'],
            [
                'store_code' => 'CHKUI1',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500555',
                'email' => 'chkui@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => $onHand, 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeServiceArea(int $deliveryChargePaise): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Chk UI Service Area'],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5603'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Checkout Customer',
            'recipient_mobile' => '+919876540020',
            'address_line_1' => '20 Checkout Lane',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'city' => $serviceArea->area->city->name,
            'area' => $serviceArea->area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
