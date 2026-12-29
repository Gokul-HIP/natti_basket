<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Livewire\Storefront\Home;
use App\Models\Area;
use App\Models\CartWeeklyBasketLine;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\InventoryReservation;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\WeeklyBasketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontWeeklyBasketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_active_basket_appears_and_future_expired_inactive_are_hidden(): void
    {
        $admin = $this->makeAdmin();
        [$product, $package] = $this->makeProduct('Tomato', 'sf-tomato', 2200, 2500);
        $this->stockProduct($product, '30.000');
        $service = app(WeeklyBasketService::class);

        $active = $service->createBasket($admin, [
            'name' => 'Live Basket',
            'description' => 'Visible now',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'items' => [['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1]],
        ]);

        $service->createBasket($admin, [
            'name' => 'Future Basket',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
            'items' => [['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1]],
        ]);

        $expired = $service->createBasket($admin, [
            'name' => 'Expired Basket',
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subHour(),
            'items' => [['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1]],
        ]);

        $inactive = $service->createBasket($admin, [
            'name' => 'Inactive Basket',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'is_active' => false,
            'items' => [['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1]],
        ]);

        Livewire::test(Home::class)
            ->assertSeeHtml('data-testid="weekly-basket-card-'.$active->id.'"')
            ->assertDontSeeHtml('data-testid="weekly-basket-card-'.$expired->id.'"')
            ->assertDontSeeHtml('data-testid="weekly-basket-card-'.$inactive->id.'"')
            ->assertDontSee('Future Basket');
    }

    public function test_basket_details_popup_and_add_to_cart_uses_configured_price(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('CUST-WB-1');
        [$tomato, $tomatoPack] = $this->makeProduct('Tomato C', 'sf-tomato-c', 2200, 2500);
        [$onion, $onionPack] = $this->makeProduct('Onion C', 'sf-onion-c', 5000, 6000);
        $this->stockProduct($tomato, '40.000');
        $this->stockProduct($onion, '40.000');

        $basket = app(WeeklyBasketService::class)->createBasket($admin, [
            'name' => 'Couple Basket',
            'description' => 'Two products',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'mrp_paise' => 9000,
            'selling_price_paise' => 6990,
            'prices_manual' => true,
            'items' => [
                ['product_id' => $tomato->id, 'product_package_id' => $tomatoPack->id, 'quantity' => 2],
                ['product_id' => $onion->id, 'product_package_id' => $onionPack->id, 'quantity' => 1],
            ],
        ]);

        Livewire::actingAs($customer)
            ->test(Home::class)
            ->call('openBasketDetail', $basket->id)
            ->assertSeeHtml('data-testid="weekly-basket-dialog"')
            ->assertSee('Tomato C')
            ->assertSee('Onion C')
            ->assertSee('₹70')
            ->call('addWeeklyBasket', $basket->id)
            ->assertDontSeeHtml('data-testid="weekly-basket-dialog"');

        $line = CartWeeklyBasketLine::query()->firstOrFail();
        $this->assertSame(6990, $line->selling_price_paise_snapshot);
        $this->assertSame(2, count($line->components_snapshot));
        $this->assertSame(0, InventoryReservation::query()->count());

        $summary = app(CartService::class)->summarizeForUser($customer);
        $this->assertSame(1, $summary['total_quantity']);
        $this->assertSame(6990, $summary['purchasable_subtotal_paise']);
        $this->assertCount(1, $summary['basket_lines']);
        $this->assertSame([], $summary['lines']);
    }

    public function test_adding_same_basket_merges_quantity_and_admin_edits_do_not_rewrite_snapshot(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('CUST-WB-2');
        [$product, $package] = $this->makeProduct('Greens', 'sf-greens', 5000, 6000);
        $this->stockProduct($product, '50.000');
        $service = app(WeeklyBasketService::class);

        $basket = $service->createBasket($admin, [
            'name' => 'Snapshot Basket',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'mrp_paise' => 6000,
            'selling_price_paise' => 4500,
            'prices_manual' => true,
            'items' => [
                ['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1],
            ],
        ]);

        $service->addToCart($customer, $basket->id, 1);
        $service->addToCart($customer, $basket->id, 1);

        $line = CartWeeklyBasketLine::query()->firstOrFail();
        $this->assertSame(2, $line->quantity);
        $this->assertSame(4500, $line->selling_price_paise_snapshot);

        $service->updateBasket($admin, $basket, [
            'selling_price_paise' => 9999,
            'mrp_paise' => 12000,
            'prices_manual' => true,
        ]);

        $this->assertSame(4500, $line->fresh()->selling_price_paise_snapshot);
        $summary = app(CartService::class)->summarizeForUser($customer);
        $this->assertSame(9000, $summary['purchasable_subtotal_paise']);
    }

    public function test_stock_validation_rejects_unavailable_components(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('CUST-WB-3');
        [$product, $package] = $this->makeProduct('Scarce', 'sf-scarce', 5000, 6000);
        $this->stockProduct($product, '1.000');

        $basket = app(WeeklyBasketService::class)->createBasket($admin, [
            'name' => 'Scarce Basket',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'items' => [
                ['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 2],
            ],
        ]);

        $this->expectException(ValidationException::class);
        app(WeeklyBasketService::class)->addToCart($customer, $basket->id, 1);
    }

    public function test_cart_page_shows_basket_line_breakdown(): void
    {
        $admin = $this->makeAdmin();
        [$customer] = $this->makeCustomer('CUST-WB-4');
        [$product, $package] = $this->makeProduct('Cart Spinach', 'sf-cart-spinach', 5000, 6000);
        $this->stockProduct($product, '20.000');

        $basket = app(WeeklyBasketService::class)->createBasket($admin, [
            'name' => 'Cart Page Basket',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'selling_price_paise' => 4000,
            'mrp_paise' => 5000,
            'prices_manual' => true,
            'items' => [
                ['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1],
            ],
        ]);

        $line = app(WeeklyBasketService::class)->addToCart($customer, $basket->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSeeHtml('data-testid="cart-basket-line-'.$line->id.'"')
            ->assertSee('Cart Page Basket')
            ->assertSee('Cart Spinach')
            ->call('increaseBasket', $line->id)
            ->assertSeeHtml('data-testid="cart-basket-total-'.$line->id.'"');

        $this->assertSame(2, $line->fresh()->quantity);
        $this->assertSame(0, InventoryReservation::query()->count());
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        return $admin;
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
    private function makeProduct(string $name, string $slug, int $sellPaise, int $mrpPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'sf-weekly-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'SFWB-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $mrpPaise,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => 'Fresh '.$name,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise,
            'actual_price_paise' => $mrpPaise,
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
            ['city_id' => $city->id, 'name' => 'SF Weekly Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'SF Weekly Hub'],
            [
                'store_code' => 'SFWB01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500333',
                'email' => 'sfwb@naatibasket.test',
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

    public function test_wb1_weekly_basket_client_sheet_drag_and_responsive_css(): void
    {
        $homeBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/home.blade.php'));
        $this->assertStringContainsString('id="weekly-basket-sheet"', $homeBlade);
        $this->assertStringContainsString('id="naati-weekly-baskets-data"', $homeBlade);
        $this->assertStringContainsString('data-wb-open', $homeBlade);
        $this->assertStringContainsString('data-wb-close', $homeBlade);
        $this->assertStringContainsString('data-wb-handle', $homeBlade);
        $this->assertStringContainsString('aria-labelledby="wb-sheet-title"', $homeBlade);
        $this->assertStringContainsString('data-testid="wb-sheet-footer"', $homeBlade);
        $this->assertStringNotContainsString('wire:click="openBasketDetail(', $homeBlade);

        $pagesCss = (string) file_get_contents(resource_path('storefront/css/pages.css'));
        $this->assertStringContainsString('max-height: 90dvh;', $pagesCss);
        $this->assertStringContainsString('overscroll-behavior: contain;', $pagesCss);
        $this->assertStringContainsString('.wb-sheet__footer', $pagesCss);
        $this->assertStringContainsString('position: sticky;', $pagesCss);
        $this->assertStringContainsString('aspect-ratio: 16 / 10;', $pagesCss);
        $this->assertStringContainsString('safe-area-inset-bottom', $pagesCss);
        $this->assertStringContainsString('.wb-sheet__head *', $pagesCss);
        $this->assertSame($pagesCss, (string) file_get_contents(public_path('storefront/css/pages.css')));

        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $this->assertStringContainsString('function bindWeeklyBasketSheet()', $homeJs);
        $this->assertStringContainsString('attachSheetDrag({', $homeJs);
        $this->assertStringContainsString('installGhostClick', $homeJs);
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
    }
}
