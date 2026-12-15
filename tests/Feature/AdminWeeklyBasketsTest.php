<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\WeeklyBaskets\Index as WeeklyBasketsIndex;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Services\WeeklyBasketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminWeeklyBasketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_create_basket_with_multiple_products_and_calculated_prices(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$tomato, $tomatoPack] = $this->makeProduct('Tomato', 'wb-tomato', 2200, 2500);
        [$onion, $onionPack] = $this->makeProduct('Onion', 'wb-onion', 5000, 6000);

        Livewire::actingAs($admin)
            ->test(WeeklyBasketsIndex::class)
            ->call('startCreate')
            ->set('name', 'Family Naati Basket')
            ->set('description', 'Weekly essentials')
            ->set('startsAt', now()->subHour()->format('Y-m-d\TH:i'))
            ->set('endsAt', now()->addDays(7)->format('Y-m-d\TH:i'))
            ->set('addProductId', (string) $tomato->id)
            ->set('addPackageId', (string) $tomatoPack->id)
            ->set('addQuantity', '2')
            ->call('addSelectedItem')
            ->set('addProductId', (string) $onion->id)
            ->set('addPackageId', (string) $onionPack->id)
            ->set('addQuantity', '1')
            ->call('addSelectedItem')
            ->call('saveBasket')
            ->assertHasNoErrors();

        $basket = WeeklyBasket::query()->firstOrFail();
        $this->assertSame('Family Naati Basket', $basket->name);
        $this->assertSame(2, $basket->items()->count());
        // Tomato 22*2 + Onion 50 = 94 sell; MRP 25*2 + 60 = 110
        $this->assertSame(9400, $basket->calculated_selling_paise);
        $this->assertSame(11000, $basket->calculated_mrp_paise);
        $this->assertSame(9400, $basket->selling_price_paise);
        $this->assertFalse($basket->prices_manual);
    }

    public function test_admin_can_override_final_prices_without_silent_overwrite(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$tomato, $tomatoPack] = $this->makeProduct('Tomato B', 'wb-tomato-b', 2200, 2500);
        [$onion, $onionPack] = $this->makeProduct('Onion B', 'wb-onion-b', 5000, 6000);

        $service = app(WeeklyBasketService::class);
        $basket = $service->createBasket($admin, [
            'name' => 'Manual Price Basket',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'mrp_paise' => 9900,
            'selling_price_paise' => 7990,
            'prices_manual' => true,
            'items' => [
                ['product_id' => $tomato->id, 'product_package_id' => $tomatoPack->id, 'quantity' => 1],
                ['product_id' => $onion->id, 'product_package_id' => $onionPack->id, 'quantity' => 1],
            ],
        ]);

        $this->assertTrue($basket->prices_manual);
        $this->assertSame(7990, $basket->selling_price_paise);
        $this->assertSame(7200, $basket->calculated_selling_paise);

        $updated = $service->updateBasket($admin, $basket, [
            'items' => [
                ['product_id' => $tomato->id, 'product_package_id' => $tomatoPack->id, 'quantity' => 2],
                ['product_id' => $onion->id, 'product_package_id' => $onionPack->id, 'quantity' => 1],
            ],
            'prices_manual' => true,
            'mrp_paise' => 9900,
            'selling_price_paise' => 7990,
        ]);

        $this->assertSame(9400, $updated->calculated_selling_paise);
        $this->assertSame(7990, $updated->selling_price_paise);
        $this->assertTrue($updated->prices_manual);
    }

    public function test_unauthorized_staff_cannot_manage_weekly_baskets(): void
    {
        $accounts = User::factory()->create(['account_status' => AccountStatus::Active]);
        $accounts->assignRole(AdminRole::AccountsStaff->value);

        Livewire::actingAs($accounts)
            ->test(WeeklyBasketsIndex::class)
            ->assertForbidden();
    }

    public function test_package_must_belong_to_product_and_end_after_start(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$product] = $this->makeProduct('Valid', 'wb-valid', 2000, 2500);
        [, $otherPackage] = $this->makeProduct('Other', 'wb-other', 2000, 2500);

        try {
            app(WeeklyBasketService::class)->createBasket($admin, [
                'name' => 'Bad package',
                'starts_at' => now(),
                'ends_at' => now()->addDay(),
                'items' => [
                    ['product_id' => $product->id, 'product_package_id' => $otherPackage->id, 'quantity' => 1],
                ],
            ]);
            $this->fail('Expected ValidationException for package ownership.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        try {
            app(WeeklyBasketService::class)->createBasket($admin, [
                'name' => 'Bad schedule',
                'starts_at' => now()->addDay(),
                'ends_at' => now(),
                'items' => [
                    ['product_id' => $product->id, 'product_package_id' => ProductPackage::query()->where('product_id', $product->id)->value('id'), 'quantity' => 1],
                ],
            ]);
            $this->fail('Expected ValidationException for schedule.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('ends_at', $exception->errors());
        }
    }

    public function test_deactivation_hides_basket_from_storefront_presenters(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$product, $package] = $this->makeProduct('Spinach', 'wb-spinach', 5000, 6000);
        $this->stockProduct($product, '20.000');

        $service = app(WeeklyBasketService::class);
        $basket = $service->createBasket($admin, [
            'name' => 'Active then inactive',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'items' => [
                ['product_id' => $product->id, 'product_package_id' => $package->id, 'quantity' => 1],
            ],
        ]);

        $this->assertNotEmpty($service->presentForStorefront());
        $service->deactivateBasket($admin, $basket);
        $this->assertSame([], $service->presentForStorefront());
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellPaise, int $mrpPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'weekly-basket-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'WB-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $mrpPaise,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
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
            ['city_id' => $city->id, 'name' => 'Weekly Basket Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Weekly Basket Hub'],
            [
                'store_code' => 'WB001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500222',
                'email' => 'wbhub@naatibasket.test',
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
