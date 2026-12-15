<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontCartLineDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_opening_cart_line_loads_product_details_and_preselects_current_package(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-1');
        [$product, $defaultPackage] = $this->makeProduct('Tomato', 'line-tomato', description: 'Farm tomato description');
        $altPackage = $this->addPackage($product, 2, 8000, 9500, false, 2);
        $this->stockProduct($product, '40.000');
        $item = app(CartService::class)->add($customer, $product->id, $altPackage->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSeeHtml('data-testid="cart-product-dialog"')
            ->assertSeeHtml('data-testid="cart-product-dialog-name"')
            ->assertSee('Tomato')
            ->assertSee('Farm tomato description')
            ->assertSeeHtml('data-testid="cart-pack-'.$defaultPackage->id.'"')
            ->assertSeeHtml('data-testid="cart-pack-'.$altPackage->id.'"')
            ->assertSet('lineDetailPackageId', $altPackage->id)
            ->assertSee('₹80');
    }

    public function test_selecting_another_package_updates_price_and_adds_separate_line(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-2');
        [$product, $defaultPackage] = $this->makeProduct('Spinach', 'line-spinach');
        $altPackage = $this->addPackage($product, 2, 6500, 8000, false, 2);
        $this->stockProduct($product, '30.000');
        $item = app(CartService::class)->add($customer, $product->id, $defaultPackage->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSet('lineDetailPackageId', $defaultPackage->id)
            ->call('selectLinePackage', $altPackage->id)
            ->assertSet('lineDetailPackageId', $altPackage->id)
            ->assertSee('₹65')
            ->call('addLinePackage')
            ->assertDontSeeHtml('data-testid="cart-product-dialog"')
            ->assertSee('Added to your basket.');

        $this->assertSame(2, CartItem::query()->count());
        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $defaultPackage->id,
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $altPackage->id,
            'quantity' => 1,
        ]);
        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($customer));
    }

    public function test_adding_same_package_merges_quantity_without_removing_original_line(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-3');
        [$product, $package] = $this->makeProduct('Onion', 'line-onion');
        $this->stockProduct($product, '25.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 2);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->call('addLinePackage');

        $this->assertSame(1, CartItem::query()->count());
        $this->assertDatabaseHas('cart_items', [
            'id' => $item->id,
            'product_package_id' => $package->id,
            'quantity' => 3,
        ]);
    }

    public function test_out_of_stock_package_cannot_be_selected_or_added(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-4');
        [$product, $defaultPackage] = $this->makeProduct('Carrot', 'line-carrot');
        $heavyPackage = $this->addPackage($product, 5, 15000, 18000, false, 2);
        // Enough for one 1kg pack only.
        $this->stockProduct($product, '1.000');
        $item = app(CartService::class)->add($customer, $product->id, $defaultPackage->id, 1);

        $component = Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSee('Out of stock')
            ->assertSet('lineDetailPackageId', $defaultPackage->id)
            ->call('selectLinePackage', $heavyPackage->id)
            ->assertSet('lineDetailPackageId', $defaultPackage->id);

        $component
            ->set('lineDetailPackageId', $heavyPackage->id)
            ->call('addLinePackage')
            ->assertSee('That package is currently unavailable.');

        $this->assertDatabaseMissing('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $heavyPackage->id,
        ]);
    }

    public function test_package_from_another_product_cannot_be_added(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-5');
        [$product, $package] = $this->makeProduct('Beans', 'line-beans');
        [$other, $otherPackage] = $this->makeProduct('Peas', 'line-peas');
        $this->stockProduct($product, '20.000');
        $this->stockProduct($other, '20.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->set('lineDetailPackageId', $otherPackage->id)
            ->call('addLinePackage')
            ->assertSee('That package is currently unavailable.');

        $this->assertDatabaseMissing('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $otherPackage->id,
        ]);
        $this->assertDatabaseHas('cart_items', [
            'id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_quantity_controls_still_work_while_details_popup_exists(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-6');
        [$product, $package] = $this->makeProduct('Coriander', 'line-coriander');
        $this->stockProduct($product, '20.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->call('closeLineDetail')
            ->call('increase', $item->id)
            ->assertDontSeeHtml('data-testid="cart-product-dialog"');

        $this->assertSame(2, $item->fresh()->quantity);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('decrease', $item->id);

        $this->assertSame(1, $item->fresh()->quantity);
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
    private function makeProduct(string $name, string $slug, string $description = ''): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'line-detail-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'LD-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 5000,
            'selling_price_paise' => 4500,
            'is_active' => true,
            'short_description' => 'Fresh '.$name,
            'description' => $description !== '' ? $description : 'Fresh '.$name,
        ]);

        $package = $this->addPackage($product, 1, 4500, 5000, true, 1);

        return [$product, $package];
    }

    private function addPackage(
        Product $product,
        int $quantity,
        int $sellingPaise,
        int $actualPaise,
        bool $isDefault,
        int $displayOrder,
    ): ProductPackage {
        return ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
            'is_default' => $isDefault,
            'display_order' => $displayOrder,
        ]);
    }

    private function stockProduct(Product $product, string $onHand): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Line Detail Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Line Detail Hub'],
            [
                'store_code' => 'LD001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500111',
                'email' => 'linedetail@naatibasket.test',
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
