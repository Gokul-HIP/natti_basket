<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\LastMinuteAdditions\Index as LastMinuteAdditionsIndex;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\LastMinuteAddition;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontCartLastMinuteAdditionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_active_scheduled_lma_appears_and_can_be_added(): void
    {
        [$customer] = $this->makeCustomer('CUST-LMA-1');
        [$anchor, $anchorPackage] = $this->makeProduct('Anchor Veg', 'anchor-veg');
        [$product, $package] = $this->makeProduct('LMA Carrot', 'lma-carrot');
        $this->stockProduct($anchor, '20.000');
        $this->stockProduct($product, '30.000');
        app(CartService::class)->add($customer, $anchor->id, $anchorPackage->id, 1);
        $this->createOffer($product, now()->subHour(), now()->addDay(), true);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSee('Last Minute Additions')
            ->assertSee('LMA Carrot')
            ->call('addSuggestion', $product->id)
            ->assertSee('LMA Carrot');

        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($customer));
        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 1,
        ]);
    }

    public function test_active_lma_appears_on_empty_cart_and_hides_when_already_in_cart(): void
    {
        [$customer] = $this->makeCustomer('CUST-LMA-EMPTY');
        [$product, $package] = $this->makeProduct('Empty Cart LMA', 'empty-cart-lma');
        $this->stockProduct($product, '12.000');
        $this->createOffer($product, now()->subHour(), now()->addDay(), true);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSee('data-testid="cart-empty"', false)
            ->assertSeeHtml('data-testid="last-minute-additions"')
            ->assertSeeHtml('data-testid="last-minute-card-empty-cart-lma"')
            ->call('addSuggestion', $product->id)
            ->assertDontSeeHtml('data-testid="last-minute-card-empty-cart-lma"');

        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 1,
        ]);
    }

    public function test_future_expired_disabled_and_oos_lma_do_not_appear(): void
    {
        [$customer] = $this->makeCustomer('CUST-LMA-2');
        [$anchor, $anchorPackage] = $this->makeProduct('Cart Anchor', 'cart-anchor');
        $this->stockProduct($anchor, '15.000');
        app(CartService::class)->add($customer, $anchor->id, $anchorPackage->id, 1);

        [$future] = $this->makeProduct('Future LMA', 'future-lma');
        [$expired] = $this->makeProduct('Expired LMA', 'expired-lma');
        [$disabled] = $this->makeProduct('Disabled LMA', 'disabled-lma');
        [$oos] = $this->makeProduct('OOS LMA', 'oos-lma');
        $this->stockProduct($future, '10.000');
        $this->stockProduct($expired, '10.000');
        $this->stockProduct($disabled, '10.000');
        // no stock for oos

        $this->createOffer($future, now()->addDay(), now()->addDays(2), true);
        $this->createOffer($expired, now()->subDays(2), now()->subHour(), true);
        $this->createOffer($disabled, now()->subHour(), now()->addDay(), false);
        $this->createOffer($oos, now()->subHour(), now()->addDay(), true);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertDontSeeHtml('data-testid="last-minute-card-future-lma"')
            ->assertDontSeeHtml('data-testid="last-minute-card-expired-lma"')
            ->assertDontSeeHtml('data-testid="last-minute-card-disabled-lma"')
            ->assertDontSeeHtml('data-testid="last-minute-card-oos-lma"');
    }

    public function test_lma_window_is_inclusive_and_admin_status_is_active(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));

        Carbon::setTestNow(Carbon::parse('2026-06-15 13:00:00', 'Asia/Kolkata'));

        [$customer] = $this->makeCustomer('CUST-LMA-INCL');
        [$anchor, $anchorPackage] = $this->makeProduct('Inclusive Anchor', 'inclusive-anchor');
        [$product] = $this->makeProduct('Inclusive LMA', 'inclusive-lma');
        $this->stockProduct($anchor, '20.000');
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($customer, $anchor->id, $anchorPackage->id, 1);

        $this->createOffer(
            $product,
            Carbon::parse('2026-06-15 12:00:00', 'Asia/Kolkata'),
            Carbon::parse('2026-06-15 13:00:00', 'Asia/Kolkata'),
            true,
        );

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSeeHtml('data-testid="last-minute-card-inclusive-lma"');

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        Livewire::actingAs($admin)
            ->test(LastMinuteAdditionsIndex::class)
            ->assertSee('Active');

        Carbon::setTestNow(Carbon::parse('2026-06-15 13:00:01', 'Asia/Kolkata'));

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertDontSeeHtml('data-testid="last-minute-card-inclusive-lma"');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'lma-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );
        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'LMA-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 4000,
            'selling_price_paise' => 3500,
            'is_active' => true,
            'short_description' => 'Fresh '.$name,
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 3500,
            'actual_price_paise' => 4000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function createOffer(Product $product, $startsAt, $endsAt, bool $active): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        LastMinuteAddition::query()->create([
            'product_id' => $product->id,
            'display_order' => 1,
            'is_active' => $active,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    private function stockProduct(Product $product, string $onHand): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'LMA Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'LMA Hub'],
            [
                'store_code' => 'LMA001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500666',
                'email' => 'lmahub@naatibasket.test',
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
}
