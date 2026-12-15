<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CartGiftClaimStatus;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Models\Area;
use App\Models\CartGiftClaim;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\CatalogueMediaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontCartGiftsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_gift_unlocks_at_threshold_and_claim_is_free(): void
    {
        [$customer] = $this->makeCustomer('CUST-GIFT-1');
        [$paidProduct, $paidPackage] = $this->makeProduct('Paid Veg', 'paid-veg', 10000);
        [$giftProduct, $giftPackage] = $this->makeProduct('Free Herbs', 'free-herbs', 2500);
        $this->stockProduct($paidProduct, '50.000');
        $this->stockProduct($giftProduct, '20.000');

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        $rule = app(CartGiftService::class)->createRule($admin, [
            'name' => 'Herbs at 100',
            'display_name' => 'Free Fresh Herbs Pack',
            'threshold_paise' => 10000,
            'product_id' => $giftProduct->id,
            'product_package_id' => $giftPackage->id,
        ]);

        $carts = app(CartService::class);
        $gifts = app(CartGiftService::class);

        $panel = $gifts->presentForUser($customer, 0);
        $this->assertSame('locked', $panel['gifts'][0]['state']);

        $carts->add($customer, $paidProduct->id, $paidPackage->id, 1);
        $summary = $carts->summarizeForUser($customer);
        $this->assertSame(10000, $summary['purchasable_subtotal_paise']);

        $panel = $gifts->presentForUser($customer, $summary['purchasable_subtotal_paise']);
        $this->assertSame('unlocked', $panel['gifts'][0]['state']);

        $claim = $gifts->claim($customer, $rule->id);
        $this->assertSame(CartGiftClaimStatus::Claimed, $claim->status);
        $this->assertSame(0, $gifts->presentForUser($customer, $summary['purchasable_subtotal_paise'])['claims'][0]['line_total_paise']);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSee('Free Fresh Herbs Pack')
            ->assertSee('Added to Basket')
            ->assertSee('FREE (₹0)');
    }

    public function test_gift_images_use_storefront_media_urls(): void
    {
        Storage::fake(CatalogueMediaService::DISK);

        [$customer] = $this->makeCustomer('CUST-GIFT-IMG');
        [$paidProduct, $paidPackage] = $this->makeProduct('Paid Greens', 'paid-greens', 10000);
        [$giftProduct, $giftPackage] = $this->makeProduct('Gift Coriander', 'gift-coriander', 1500);
        $this->stockProduct($paidProduct, '50.000');
        $this->stockProduct($giftProduct, '20.000');

        $path = CatalogueMediaService::DIRECTORY_PRODUCTS.'/gift.jpg';
        Storage::disk(CatalogueMediaService::DISK)->put($path, 'fake-gift-bytes');
        ProductImage::query()->create([
            'product_id' => $giftProduct->id,
            'disk' => CatalogueMediaService::DISK,
            'path' => $path,
            'original_name' => 'gift.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 15,
            'is_primary' => true,
            'display_order' => 1,
        ]);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        app(CartGiftService::class)->createRule($admin, [
            'name' => 'Coriander at 100',
            'display_name' => 'Free Coriander',
            'threshold_paise' => 10000,
            'product_id' => $giftProduct->id,
            'product_package_id' => $giftPackage->id,
        ]);

        app(CartService::class)->add($customer, $paidProduct->id, $paidPackage->id, 1);
        $panel = app(CartGiftService::class)->presentForUser($customer, 10000);
        $imageUrl = $panel['gifts'][0]['image_url'];

        $this->assertStringContainsString('/storefront/catalogue-media/', $imageUrl);
        $this->assertStringNotContainsString('/admin/catalogue-media/', $imageUrl);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSee($imageUrl, false)
            ->assertSee('Free Coriander')
            ->assertSeeHtml('<svg');
    }

    public function test_duplicate_claim_is_prevented_and_ineligibility_restores(): void
    {
        [$customer] = $this->makeCustomer('CUST-GIFT-2');
        [$paidProduct, $paidPackage] = $this->makeProduct('Paid Roots', 'paid-roots', 10000);
        [$giftProduct, $giftPackage] = $this->makeProduct('Seasonal Pack', 'seasonal-pack', 6500);
        $this->stockProduct($paidProduct, '40.000');
        $this->stockProduct($giftProduct, '10.000');

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        $rule = app(CartGiftService::class)->createRule($admin, [
            'name' => 'Seasonal at 100',
            'threshold_paise' => 10000,
            'product_id' => $giftProduct->id,
            'product_package_id' => $giftPackage->id,
        ]);

        $carts = app(CartService::class);
        $gifts = app(CartGiftService::class);
        $item = $carts->add($customer, $paidProduct->id, $paidPackage->id, 1);
        $gifts->claim($customer, $rule->id);

        try {
            $gifts->claim($customer, $rule->id);
            $this->fail('Expected duplicate claim to fail.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $this->assertSame(1, CartGiftClaim::query()->count());

        $carts->updateQuantity($customer, $item->id, 1);
        // Drop below threshold by reducing paid qty to zero via remove.
        $carts->remove($customer, $item->id);
        $panel = $gifts->presentForUser($customer, 0);
        $this->assertSame(CartGiftClaimStatus::Ineligible->value, $panel['claims'][0]['status']);
        $this->assertTrue($panel['has_ineligible_claims']);

        $carts->add($customer, $paidProduct->id, $paidPackage->id, 1);
        $summary = $carts->summarizeForUser($customer);
        $panel = $gifts->presentForUser($customer, $summary['purchasable_subtotal_paise']);
        $this->assertSame(CartGiftClaimStatus::Claimed->value, $panel['claims'][0]['status']);
        $this->assertFalse($panel['has_ineligible_claims']);
        $this->assertSame(1, CartGiftClaim::query()->count());
    }

    public function test_admin_customer_cart_shows_claimed_gifts(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$profile, $customer] = $this->makeCustomer('CUST-GIFT-ADM');
        [$paidProduct, $paidPackage] = $this->makeProduct('Admin Paid', 'admin-paid', 10000);
        [$giftProduct, $giftPackage] = $this->makeProduct('Admin Gift', 'admin-gift', 2000);
        $this->stockProduct($paidProduct, '20.000');
        $this->stockProduct($giftProduct, '5.000');

        $rule = app(CartGiftService::class)->createRule($admin, [
            'name' => 'Admin gift rule',
            'display_name' => 'Admin Free Gift',
            'threshold_paise' => 10000,
            'product_id' => $giftProduct->id,
            'product_package_id' => $giftPackage->id,
        ]);
        app(CartService::class)->add($customer, $paidProduct->id, $paidPackage->id, 1);
        app(CartGiftService::class)->claim($customer, $rule->id);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'cart')
            ->assertSee('Admin Free Gift')
            ->assertSee('Claimed')
            ->assertSee('₹0.00')
            ->assertSeeHtml('data-testid="admin-customer-cart-gifts"');
    }

    /**
     * @return array{0: User}|array{0: CustomerProfile, 1: User}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        if (str_starts_with($code, 'CUST-GIFT-ADM')) {
            return [$profile, $user];
        }

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellingPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'gift-cart-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );
        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'SKU-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellingPaise + 500,
            'selling_price_paise' => $sellingPaise,
            'is_active' => true,
            'short_description' => 'Farm fresh '.$name,
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $sellingPaise + 500,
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
            ['city_id' => $city->id, 'name' => 'Gift Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Gift Hub'],
            [
                'store_code' => 'GIFT01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500777',
                'email' => 'gifthub@naatibasket.test',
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
