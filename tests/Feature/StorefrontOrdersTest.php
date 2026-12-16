<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customerUser;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $product;

    private ServiceArea $serviceArea;

    private LocalStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'Bengaluru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $this->serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Indiranagar Zone',
            'pincode' => '560038',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $this->store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Store Alpha',
            'contact_person' => 'Manager A',
            'mobile_number' => '9876543201',
            'address' => '100 Market St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$this->serviceArea->id]);

        $this->customerUser = User::factory()->create([
            'name' => 'Order Customer',
            'account_status' => AccountStatus::Active,
        ]);
        $this->customerUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create([
            'user_id' => $this->customerUser->id,
            'customer_code' => 'CUST-ORD-1',
        ]);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $this->serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Order Customer',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $category = Category::create(['name' => 'Greens', 'slug' => 'greens', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Farm Fresh Palak',
            'slug' => 'farm-fresh-palak',
            'sku' => 'NB-PAL-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 60000,
            'selling_price_paise' => 55000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock(
            $this->admin,
            $this->store,
            $this->product,
            'opening_stock',
            '50',
            'Initial'
        );
    }

    public function test_guest_orders_page_redirects_to_login(): void
    {
        Livewire::test(StorefrontOrders::class)
            ->assertRedirect(route('login', ['redirect' => route('storefront.orders')]));
    }

    public function test_customer_with_no_orders_sees_empty_state(): void
    {
        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class)
            ->assertSee('No previous orders?')
            ->assertSee('Browse Fresh Produce');
    }

    public function test_authenticated_customer_can_view_order_history_details(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class)
            ->assertDontSee('No previous orders?')
            ->assertSee($order->order_code)
            ->assertSee('Farm Fresh Palak')
            ->assertSee('2 × 1 kg')
            ->assertSee($order->order_status->label())
            ->assertSee($order->payment_status->label())
            ->assertSee(StorefrontOrders::formatPaise((int) $order->payable_amount_paise));
    }

    public function test_customer_can_open_order_detail_and_see_totals_and_address(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertSee('Order #'.$order->order_code)
            ->assertSee($order->order_code)
            ->assertSee('Farm Fresh Palak')
            ->assertSee('Items Subtotal')
            ->assertSee('Delivery Charge')
            ->assertSee('Grand Total')
            ->assertSee('Order Customer')
            ->assertSee('100 Feet Road')
            ->assertSee('560038');
    }

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        $otherUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $otherUser->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create([
            'user_id' => $otherUser->id,
            'customer_code' => 'CUST-ORD-2',
        ]);

        Livewire::actingAs($otherUser)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertForbidden();

        $this->actingAs($otherUser)
            ->get(route('storefront.orders.show', $order->order_code))
            ->assertForbidden();
    }

    public function test_direct_numeric_id_cannot_bypass_ownership(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        $otherUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $otherUser->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create([
            'user_id' => $otherUser->id,
            'customer_code' => 'CUST-ORD-3',
        ]);

        $this->actingAs($otherUser)
            ->get('/orders/'.$order->id)
            ->assertForbidden();
    }

    public function test_admin_order_show_remains_available(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        Livewire::actingAs($this->admin)
            ->test(Show::class, ['order' => $order])
            ->assertSuccessful()
            ->assertSee($order->order_code)
            ->assertSee('Farm Fresh Palak');
    }

    public function test_order_filters_and_counts_work(): void
    {
        $active = $this->createCustomerOrder(quantity: '2');
        $delivered = $this->createCustomerOrder(quantity: '2');
        $cancelled = $this->createCustomerOrder(quantity: '2');

        $delivered->forceFill([
            'order_status' => OrderStatus::Completed,
            'delivered_at' => now(),
            'completed_at' => now(),
        ])->save();

        $cancelled->forceFill([
            'order_status' => OrderStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => 'Customer requested cancellation',
        ])->save();

        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class)
            ->assertSeeHtml('All Orders <small>(3)</small>')
            ->assertSeeHtml('Active &amp; Out for Delivery <small>(1)</small>')
            ->assertSeeHtml('Delivered <small>(1)</small>')
            ->assertSeeHtml('Cancelled <small>(1)</small>')
            ->call('setFilter', 'delivered')
            ->assertSee($delivered->order_code)
            ->assertDontSee($active->order_code)
            ->assertDontSee($cancelled->order_code)
            ->call('setFilter', 'cancelled')
            ->assertSee($cancelled->order_code)
            ->assertDontSee($active->order_code)
            ->call('setFilter', 'active')
            ->assertSee($active->order_code)
            ->assertDontSee($delivered->order_code);
    }

    public function test_search_by_order_number_and_product_name(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class)
            ->set('search', $order->order_code)
            ->assertSee($order->order_code)
            ->assertSee('Farm Fresh Palak')
            ->set('search', 'Palak')
            ->assertSee($order->order_code)
            ->set('search', 'NoSuchProduceXYZ')
            ->assertSee('No matching orders');
    }

    public function test_historical_totals_are_not_recalculated_from_current_prices(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');
        $storedTotal = (int) $order->payable_amount_paise;
        $storedUnit = (int) $order->items->first()->unit_price_paise;

        $this->product->update([
            'selling_price_paise' => 99000,
            'actual_price_paise' => 100000,
        ]);

        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertSee(StorefrontOrders::formatPaise($storedTotal))
            ->assertSee(StorefrontOrders::formatPaise($storedUnit).' each')
            ->assertDontSee('₹990');
    }

    private function createCustomerOrder(string $quantity = '2'): Order
    {
        return app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
            'delivery_charge_paise' => 4000,
            'assigned_store_id' => $this->store->id,
            'assignment_mode' => 'store',
        ]);
    }
}
