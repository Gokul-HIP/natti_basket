<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\OrderConfirmation;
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

class StorefrontOrdersPopupAndUrlTest extends TestCase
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
            'name' => 'Popup Customer',
            'account_status' => AccountStatus::Active,
        ]);
        $this->customerUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create([
            'user_id' => $this->customerUser->id,
            'customer_code' => 'CUST-POPUP-1',
        ]);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $this->serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Popup Customer',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $category = Category::create([
            'name' => 'Leafy Greens',
            'slug' => 'leafy-greens',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Fresh Coriander',
            'slug' => 'fresh-coriander',
            'sku' => 'NB-COR-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 55000,
            'actual_price_paise' => 60000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock(
            $this->admin,
            $this->store,
            $this->product,
            'opening_stock',
            '50',
            'Initial stock'
        );
    }

    public function test_orders_page_contains_no_order_id_links_and_opens_popup_via_wire_click(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        $response = $this->actingAs($this->customerUser)->get(route('storefront.orders'));
        $response->assertOk();
        $response->assertDontSee('/orders/'.$order->order_code, false);

        Livewire::actingAs($this->customerUser)
            ->test(StorefrontOrders::class)
            ->assertSet('viewingOrderCode', null)
            ->call('openOrder', $order->order_code)
            ->assertSet('viewingOrderCode', $order->order_code)
            ->assertSeeHtml('data-testid="order-detail-dialog"')
            ->assertSee('Order #'.$order->order_code)
            ->call('closeOrder')
            ->assertSet('viewingOrderCode', null)
            ->assertDontSeeHtml('data-testid="order-detail-dialog"');
    }

    public function test_signed_in_user_cannot_open_another_users_order_via_open_order(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        $otherUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $otherUser->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create([
            'user_id' => $otherUser->id,
            'customer_code' => 'CUST-POPUP-2',
        ]);

        Livewire::actingAs($otherUser)
            ->test(StorefrontOrders::class)
            ->call('openOrder', $order->order_code)
            ->assertForbidden();
    }

    public function test_order_confirmation_uses_session_without_query_string_and_view_order_opens_popup(): void
    {
        $order = $this->createCustomerOrder(quantity: '2');

        $this->actingAs($this->customerUser)
            ->withSession(['storefront.confirmed_order_code' => $order->order_code])
            ->get(route('storefront.order-confirmation'))
            ->assertOk()
            ->assertSee('Thank you, Popup!')
            ->assertSee($order->order_code)
            ->assertDontSee('/orders/'.$order->order_code, false);

        $this->withSession(['storefront.confirmed_order_code' => $order->order_code]);

        Livewire::actingAs($this->customerUser)
            ->test(OrderConfirmation::class)
            ->call('viewOrder')
            ->assertRedirect(route('storefront.orders'));

        $this->assertSame($order->order_code, session('storefront.open_order_code'));

        $this->actingAs($this->customerUser)
            ->withSession(['storefront.open_order_code' => $order->order_code])
            ->get(route('storefront.orders'))
            ->assertOk()
            ->assertSeeHtml('data-testid="order-detail-dialog"')
            ->assertSee('Order #'.$order->order_code);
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
