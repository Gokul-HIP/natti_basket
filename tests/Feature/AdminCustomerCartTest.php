<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\WishlistService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCustomerCartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_view_customer_cart_tab_with_products(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        [$profile, $user] = $this->makeCustomer('CUST-CART-ADM-1');
        [$product, $package] = $this->makeProductWithPackage('Admin Cart Tomato', 'admin-cart-tomato');
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'cart')
            ->assertSet('tab', 'cart')
            ->assertSee('Admin Cart Tomato')
            ->assertSee('Greens')
            ->assertSee('₹45.00')
            ->assertSeeHtml('data-testid="admin-cart-count"')
            ->assertSee('1 product')
            ->assertSee('2 qty');
    }

    public function test_admin_sees_empty_cart_state(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$profile] = $this->makeCustomer('CUST-CART-EMPTY');

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'cart')
            ->assertSee('This customer currently has no products in their cart.')
            ->assertSee('0 products');
    }

    public function test_cart_tab_is_isolated_per_customer(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        [$profileA, $userA] = $this->makeCustomer('CUST-CART-A');
        [$profileB, $userB] = $this->makeCustomer('CUST-CART-B');
        [$productA, $packageA] = $this->makeProductWithPackage('Alpha Cart', 'alpha-cart');
        [$productB, $packageB] = $this->makeProductWithPackage('Beta Cart', 'beta-cart');
        $this->stockProduct($productA, '10.000');
        $this->stockProduct($productB, '10.000');
        app(CartService::class)->add($userA, $productA->id, $packageA->id, 1);
        app(CartService::class)->add($userB, $productB->id, $packageB->id, 1);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profileA])
            ->call('setTab', 'cart')
            ->assertSee('Alpha Cart')
            ->assertDontSee('Beta Cart');

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profileB])
            ->call('setTab', 'cart')
            ->assertSee('Beta Cart')
            ->assertDontSee('Alpha Cart');
    }

    public function test_wishlist_tab_still_works_alongside_cart(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        [$profile, $user] = $this->makeCustomer('CUST-CART-WL');
        [$cartProduct, $package] = $this->makeProductWithPackage('Cart Only', 'cart-only');
        $wishProduct = $this->makeProduct('Wish Only', 'wish-only');
        $this->stockProduct($cartProduct, '8.000');
        app(CartService::class)->add($user, $cartProduct->id, $package->id, 1);
        app(WishlistService::class)->add($user, $wishProduct);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'cart')
            ->assertSee('Cart Only')
            ->assertDontSee('Wish Only')
            ->call('setTab', 'wishlist')
            ->assertSee('Wish Only')
            ->assertDontSee('Cart Only');
    }

    public function test_admin_cart_tab_is_read_only(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$profile, $user] = $this->makeCustomer('CUST-CART-RO');
        [$product, $package] = $this->makeProductWithPackage('Readonly Cart', 'readonly-cart');
        $this->stockProduct($product, '5.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'cart')
            ->assertSee('Readonly Cart')
            ->assertDontSee('wire:click="increase')
            ->assertDontSee('Remove from cart');
    }

    public function test_staff_without_customers_view_cannot_open_customer_show(): void
    {
        $accounts = User::factory()->create(['account_status' => AccountStatus::Active]);
        $accounts->assignRole(AdminRole::AccountsStaff->value);
        [$profile, $user] = $this->makeCustomer('CUST-CART-DENY');
        [$product, $package] = $this->makeProductWithPackage('Denied Cart', 'denied-cart');
        $this->stockProduct($product, '5.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($accounts)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertForbidden();
    }

    /**
     * @return array{0: CustomerProfile, 1: User}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        return [$profile, $user];
    }

    private function makeProduct(string $name, string $slug): Product
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'SKU-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 5000,
            'selling_price_paise' => 4500,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProductWithPackage(string $name, string $slug): array
    {
        $product = $this->makeProduct($name, $slug);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5000,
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
            ['city_id' => $city->id, 'name' => 'Admin Cart Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Admin Cart Hub'],
            [
                'store_code' => 'ACH001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500888',
                'email' => 'admincarthub@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            [
                'local_store_id' => $store->id,
                'product_id' => $product->id,
            ],
            [
                'quantity_on_hand' => $onHand,
                'reserved_quantity' => '0.000',
                'is_active' => true,
            ],
        );
    }
}
