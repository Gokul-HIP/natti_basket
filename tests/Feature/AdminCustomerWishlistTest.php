<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Models\Category;
use App\Models\CustomerProfile;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use App\Models\Wishlist;
use App\Services\WishlistService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCustomerWishlistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_view_customer_wishlist_tab_with_products(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        [$profile, $user] = $this->makeCustomer('CUST-WL-1');
        $product = $this->makeProduct('Wishlist Tomato', 'wishlist-tomato');
        ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5000,
            'is_default' => true,
            'display_order' => 1,
        ]);
        app(WishlistService::class)->add($user, $product);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wishlist')
            ->assertSet('tab', 'wishlist')
            ->assertSee('Wishlist Tomato')
            ->assertSee('Greens')
            ->assertSee('₹45.00')
            ->assertSeeHtml('data-testid="admin-wishlist-count"')
            ->assertSee('1 product');
    }

    public function test_admin_sees_empty_wishlist_state(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$profile] = $this->makeCustomer('CUST-WL-EMPTY');

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wishlist')
            ->assertSee('This customer has not added any products to their wishlist yet.')
            ->assertSee('0 products');
    }

    public function test_wishlist_tab_is_isolated_per_customer(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        [$profileA, $userA] = $this->makeCustomer('CUST-WL-A');
        [$profileB, $userB] = $this->makeCustomer('CUST-WL-B');
        $productA = $this->makeProduct('Alpha Greens', 'alpha-greens');
        $productB = $this->makeProduct('Beta Roots', 'beta-roots');
        app(WishlistService::class)->add($userA, $productA);
        app(WishlistService::class)->add($userB, $productB);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profileA])
            ->call('setTab', 'wishlist')
            ->assertSee('Alpha Greens')
            ->assertDontSee('Beta Roots');

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profileB])
            ->call('setTab', 'wishlist')
            ->assertSee('Beta Roots')
            ->assertDontSee('Alpha Greens');
    }

    public function test_unpublished_wishlist_product_does_not_break_admin_tab(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        [$profile, $user] = $this->makeCustomer('CUST-WL-UNPUB');
        $product = $this->makeProduct('Hidden Leaf', 'hidden-leaf');
        Wishlist::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
        ]);
        $product->update(['is_active' => false]);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wishlist')
            ->assertSee('Hidden Leaf')
            ->assertSee('Unavailable / unpublished')
            ->assertSee('1 product');
    }

    public function test_staff_without_customers_view_cannot_open_customer_show(): void
    {
        $accounts = User::factory()->create(['account_status' => AccountStatus::Active]);
        $accounts->assignRole(AdminRole::AccountsStaff->value);
        [$profile, $user] = $this->makeCustomer('CUST-WL-DENY');
        $product = $this->makeProduct('Denied Item', 'denied-item');
        app(WishlistService::class)->add($user, $product);

        Livewire::actingAs($accounts)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertForbidden();
    }

    public function test_existing_overview_tab_still_works_with_wishlist_present(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$profile, $user] = $this->makeCustomer('CUST-WL-TABS');
        $product = $this->makeProduct('Tab Safe Item', 'tab-safe-item');
        app(WishlistService::class)->add($user, $product);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertSet('tab', 'overview')
            ->assertSee($profile->customer_code)
            ->call('setTab', 'wishlist')
            ->assertSee('Tab Safe Item')
            ->call('setTab', 'overview')
            ->assertSet('tab', 'overview')
            ->assertSee($profile->customer_code);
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
}
