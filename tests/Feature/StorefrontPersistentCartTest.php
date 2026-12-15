<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\CartItemAvailability;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\CatalogueMediaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontPersistentCartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_authenticated_customer_can_create_cart_and_add_product_package(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-1');
        [$product, $package] = $this->makeProductWithPackage('Cart Tomato', 'cart-tomato-1');
        $this->stockProduct($product, '50.000');

        $item = app(CartService::class)->add($user, $product->id, $package->id, 2);

        $this->assertDatabaseHas('carts', ['user_id' => $user->id]);
        $this->assertDatabaseHas('cart_items', [
            'id' => $item->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 2,
        ]);
        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($user));
    }

    public function test_adding_same_product_package_increases_quantity_instead_of_duplicating(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-DUP');
        [$product, $package] = $this->makeProductWithPackage('Dup Greens', 'dup-greens');
        $this->stockProduct($product, '20.000');
        $carts = app(CartService::class);

        $carts->add($user, $product->id, $package->id, 1);
        $carts->add($user, $product->id, $package->id, 3);

        $this->assertSame(1, CartItem::query()->count());
        $this->assertSame(4, CartItem::query()->value('quantity'));
    }

    public function test_customer_can_update_and_remove_cart_item(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-UPD');
        [$product, $package] = $this->makeProductWithPackage('Update Root', 'update-root');
        $this->stockProduct($product, '30.000');
        $carts = app(CartService::class);
        $item = $carts->add($user, $product->id, $package->id, 2);

        $carts->updateQuantity($user, $item->id, 5);
        $this->assertSame(5, $item->fresh()->quantity);

        $this->assertTrue($carts->remove($user, $item->id));
        $this->assertDatabaseMissing('cart_items', ['id' => $item->id]);
    }

    public function test_customer_cannot_access_another_customers_cart_item(): void
    {
        [$userA] = $this->makeCustomer('CUST-CART-A');
        [$userB] = $this->makeCustomer('CUST-CART-B');
        [$product, $package] = $this->makeProductWithPackage('Private Leaf', 'private-leaf');
        $this->stockProduct($product, '10.000');
        $carts = app(CartService::class);
        $item = $carts->add($userA, $product->id, $package->id, 1);

        $this->assertNull($carts->updateQuantity($userB, $item->id, 9));
        $this->assertFalse($carts->remove($userB, $item->id));
        $this->assertSame(1, $item->fresh()->quantity);
    }

    public function test_invalid_product_and_package_combinations_are_rejected(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-INV');
        [$product, $package] = $this->makeProductWithPackage('Valid Item', 'valid-item');
        [$otherProduct, $otherPackage] = $this->makeProductWithPackage('Other Item', 'other-item');
        $this->stockProduct($product, '10.000');
        $this->stockProduct($otherProduct, '10.000');
        $carts = app(CartService::class);

        try {
            $carts->add($user, 999999, $package->id, 1);
            $this->fail('Expected ValidationException for invalid product.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('product_id', $exception->errors());
        }

        try {
            $carts->add($user, $product->id, $otherPackage->id, 1);
            $this->fail('Expected ValidationException for mismatched package.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('product_package_id', $exception->errors());
        }
    }

    public function test_unpublished_products_cannot_be_added(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-UNPUB');
        [$product, $package] = $this->makeProductWithPackage('Hidden Cart', 'hidden-cart');
        $product->update(['is_active' => false]);

        $this->expectException(ValidationException::class);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
    }

    public function test_server_side_price_is_used_and_totals_are_accurate(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-PRICE');
        [$product, $package] = $this->makeProductWithPackage('Priced Item', 'priced-item', 4500, 5000);
        $this->stockProduct($product, '25.000');
        $carts = app(CartService::class);
        $carts->add($user, $product->id, $package->id, 3);

        $summary = $carts->summarizeForUser($user);
        $this->assertSame(13500, $summary['purchasable_subtotal_paise']);
        $this->assertSame(4500, $summary['lines'][0]['unit_price_paise']);
        $this->assertTrue($summary['lines'][0]['is_purchasable']);
    }

    public function test_invalid_quantities_are_rejected(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-QTY');
        [$product, $package] = $this->makeProductWithPackage('Qty Item', 'qty-item');
        $this->stockProduct($product, '10.000');
        $carts = app(CartService::class);
        $item = $carts->add($user, $product->id, $package->id, 1);

        $this->expectException(ValidationException::class);
        $carts->updateQuantity($user, $item->id, 0);
    }

    public function test_guest_to_customer_cart_merge_works_and_skips_invalid_lines(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-MERGE');
        [$product, $package] = $this->makeProductWithPackage('Merge Item', 'merge-item');
        $this->stockProduct($product, '40.000');
        $carts = app(CartService::class);
        $carts->add($user, $product->id, $package->id, 1);

        $result = $carts->mergeGuestLines($user, [
            [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 2,
                'key' => 'Merge Item',
            ],
            [
                'product_id' => 999999,
                'product_package_id' => 999999,
                'quantity' => 1,
                'key' => 'Ghost Item',
            ],
        ]);

        $this->assertCount(1, $result['merged']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame(3, CartItem::query()->value('quantity'));
        $this->assertSame('Ghost Item', $result['skipped'][0]['key']);
    }

    public function test_out_of_stock_items_remain_visible_and_are_excluded_from_subtotal(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-OOS');
        [$product, $package] = $this->makeProductWithPackage('Dry Well', 'dry-well');
        $this->stockProduct($product, '1.000');
        $carts = app(CartService::class);
        $carts->add($user, $product->id, $package->id, 1);
        // Drain stock after the item is already in cart.
        StoreInventory::query()->where('product_id', $product->id)->update([
            'quantity_on_hand' => '0.000',
            'reserved_quantity' => '0.000',
        ]);

        $summary = $carts->summarizeForUser($user);
        $this->assertSame(CartItemAvailability::OutOfStock, $summary['lines'][0]['availability']);
        $this->assertSame(0, $summary['purchasable_subtotal_paise']);
        $this->assertSame(1, $summary['unavailable_count']);
        $this->assertFalse($summary['lines'][0]['can_increase']);
    }

    public function test_stock_limit_keeps_price_and_rejects_quantity_above_available(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-LIMIT');
        [$product, $package] = $this->makeProductWithPackage('Limited Stock', 'limited-stock', 5000, 6000);
        $this->stockProduct($product, '4.000');
        $carts = app(CartService::class);
        $item = $carts->add($user, $product->id, $package->id, 1);

        $carts->updateQuantity($user, $item->id, 4);
        $summary = $carts->summarizeForUser($user);
        $this->assertSame(4, $summary['lines'][0]['quantity']);
        $this->assertSame(20000, $summary['lines'][0]['line_total_paise']);
        $this->assertTrue($summary['lines'][0]['is_purchasable']);
        $this->assertFalse($summary['lines'][0]['can_increase']);
        $this->assertSame('Only 4 units are available.', $summary['lines'][0]['availability_message']);
        $this->assertSame(CartItemAvailability::Available, $summary['lines'][0]['availability']);

        try {
            $carts->updateQuantity($user, $item->id, 5);
            $this->fail('Expected ValidationException when exceeding stock.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Only 4 units are available.', $exception->getMessage());
        }

        $this->assertSame(4, $item->fresh()->quantity);
        $this->assertSame(20000, $carts->summarizeForUser($user)['lines'][0]['line_total_paise']);
    }

    public function test_cart_api_add_update_remove_and_status(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-API');
        [$product, $package] = $this->makeProductWithPackage('Api Item', 'api-item');
        $this->stockProduct($product, '15.000');

        $this->actingAs($user)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('count', 2);

        $itemId = CartItem::query()->value('id');

        $this->actingAs($user)
            ->patchJson(route('storefront.cart.items.update', $itemId), ['quantity' => 4])
            ->assertOk()
            ->assertJsonPath('count', 4);

        $this->actingAs($user)
            ->getJson(route('storefront.cart.status'))
            ->assertOk()
            ->assertJsonPath('count', 4);

        $this->actingAs($user)
            ->deleteJson(route('storefront.cart.items.destroy', $itemId))
            ->assertOk()
            ->assertJsonPath('count', 0);
    }

    public function test_authenticated_cart_page_shows_persistent_lines(): void
    {
        [$user] = $this->makeCustomer('CUST-CART-PAGE');
        [$product, $package] = $this->makeProductWithPackage('Page Tomato', 'page-tomato');
        $this->stockProduct($product, '12.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Livewire::actingAs($user)
            ->test(StorefrontCart::class)
            ->assertSee('Page Tomato')
            ->assertSee('data-cart-mode="server"', false)
            ->assertSee('Minimum Order: ₹1,000');
    }

    public function test_cart_line_images_use_storefront_media_urls_and_icons_render(): void
    {
        Storage::fake(CatalogueMediaService::DISK);

        [$user] = $this->makeCustomer('CUST-CART-IMG');
        [$product, $package] = $this->makeProductWithPackage('Image Spinach', 'image-spinach');
        $this->stockProduct($product, '12.000');

        $path = CatalogueMediaService::DIRECTORY_PRODUCTS.'/spinach.jpg';
        Storage::disk(CatalogueMediaService::DISK)->put($path, 'fake-image-bytes');
        ProductImage::query()->create([
            'product_id' => $product->id,
            'disk' => CatalogueMediaService::DISK,
            'path' => $path,
            'original_name' => 'spinach.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 16,
            'is_primary' => true,
            'display_order' => 1,
        ]);

        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $summary = app(CartService::class)->summarizeForUser($user);
        $imageUrl = $summary['lines'][0]['image_url'];

        $this->assertStringContainsString('/storefront/catalogue-media/', $imageUrl);
        $this->assertStringNotContainsString('/admin/catalogue-media/', $imageUrl);

        Livewire::actingAs($user)
            ->test(StorefrontCart::class)
            ->assertSee($imageUrl, false)
            ->assertSeeHtml('<svg')
            ->assertSeeHtml('viewBox="0 0 24 24"');
    }

    public function test_guest_cart_page_keeps_client_mode(): void
    {
        $this->get(route('storefront.cart'))
            ->assertOk()
            ->assertSee('data-cart-mode="guest"', false)
            ->assertSee('"authenticated":false', false);
    }

    public function test_order_summary_uses_service_area_delivery_charge_in_total(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-CART-DELIVERY');
        [$product, $package] = $this->makeProductWithPackage('Delivery Tomato', 'delivery-tomato', 5000);
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        $serviceArea = $this->makeServiceArea(2500);
        CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Delivery Customer',
            'recipient_mobile' => '+919876543210',
            'address_line_1' => '12 Farm Lane',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'city' => $serviceArea->area->city->name,
            'area' => $serviceArea->area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);

        $summary = app(CartService::class)->summarizeForUser($user->fresh());
        $this->assertTrue($summary['delivery_is_configured']);
        $this->assertFalse($summary['delivery_is_free']);
        $this->assertSame(2500, $summary['delivery_charge_paise']);
        $this->assertSame(10000 + 2500, $summary['total_payable_paise']);

        Livewire::actingAs($user)
            ->test(StorefrontCart::class)
            ->assertSeeHtml('data-testid="cart-delivery-charge"')
            ->assertSeeHtml('data-testid="cart-total-payable"')
            ->assertSee('₹25')
            ->assertSee('₹125')
            ->assertDontSeeHtml('>Free</dd>');
    }

    public function test_explicit_zero_service_area_delivery_charge_remains_free(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-CART-FREE-DEL');
        [$product, $package] = $this->makeProductWithPackage('Free Delivery Greens', 'free-del-greens', 4000);
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $serviceArea = $this->makeServiceArea(0);
        CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Free Delivery Customer',
            'recipient_mobile' => '+919876543211',
            'address_line_1' => '8 Hub Road',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'city' => $serviceArea->area->city->name,
            'area' => $serviceArea->area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);

        $summary = app(CartService::class)->summarizeForUser($user->fresh());
        $this->assertTrue($summary['delivery_is_free']);
        $this->assertSame(0, $summary['delivery_charge_paise']);
        $this->assertSame(4000, $summary['total_payable_paise']);

        Livewire::actingAs($user)
            ->test(StorefrontCart::class)
            ->assertSeeHtml('data-testid="cart-delivery-charge"')
            ->assertSee('Free');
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
    private function makeProductWithPackage(
        string $name,
        string $slug,
        int $sellingPaise = 4500,
        int $actualPaise = 5000,
    ): array {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'cart-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'SKU-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $actualPaise,
            'selling_price_paise' => $sellingPaise,
            'is_active' => true,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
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
            ['city_id' => $city->id, 'name' => 'Cart Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Cart Hub'],
            [
                'store_code' => 'CART001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500999',
                'email' => 'carthub@naatibasket.test',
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

    private function makeServiceArea(int $deliveryChargePaise): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $city->forceFill(['is_active' => true])->save();

        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Cart Delivery Area'],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5600'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'daily_capacity' => null,
            'is_active' => true,
        ])->fresh(['area.city']);
    }
}
