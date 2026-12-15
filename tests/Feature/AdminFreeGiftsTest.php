<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\FreeGifts\Index as FreeGiftsIndex;
use App\Models\CartGiftClaim;
use App\Models\CartGiftRule;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use App\Services\CartGiftService;
use App\Services\CartService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminFreeGiftsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_create_and_edit_gift_rules(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$product, $package] = $this->makeGiftProduct('Herbs Pack', 'herbs-pack');

        Livewire::actingAs($admin)
            ->test(FreeGiftsIndex::class)
            ->call('startCreate')
            ->set('name', 'Herbs milestone')
            ->set('displayName', 'Free Fresh Herbs Pack')
            ->set('thresholdRupees', '100')
            ->set('productId', (string) $product->id)
            ->set('packageId', (string) $package->id)
            ->call('saveRule')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('cart_gift_rules', [
            'name' => 'Herbs milestone',
            'threshold_paise' => 10000,
            'product_id' => $product->id,
            'is_active' => true,
        ]);

        $rule = CartGiftRule::query()->firstOrFail();

        Livewire::actingAs($admin)
            ->test(FreeGiftsIndex::class)
            ->call('startEdit', $rule->id)
            ->set('thresholdRupees', '150')
            ->call('saveRule')
            ->assertHasNoErrors();

        $this->assertSame(15000, $rule->fresh()->threshold_paise);
    }

    public function test_unauthorized_staff_cannot_manage_gift_rules(): void
    {
        $accounts = User::factory()->create(['account_status' => AccountStatus::Active]);
        $accounts->assignRole(AdminRole::AccountsStaff->value);

        Livewire::actingAs($accounts)
            ->test(FreeGiftsIndex::class)
            ->assertForbidden();
    }

    public function test_package_must_belong_to_selected_product(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$product] = $this->makeGiftProduct('Gift A', 'gift-a');
        [, $otherPackage] = $this->makeGiftProduct('Gift B', 'gift-b');

        $this->expectException(ValidationException::class);
        app(CartGiftService::class)->createRule($admin, [
            'name' => 'Bad package',
            'threshold_paise' => 10000,
            'product_id' => $product->id,
            'product_package_id' => $otherPackage->id,
        ]);
    }

    public function test_rule_with_claims_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        [$product, $package] = $this->makeGiftProduct('Claimed Gift', 'claimed-gift');
        $rule = app(CartGiftService::class)->createRule($admin, [
            'name' => 'Claimed milestone',
            'threshold_paise' => 10000,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
        ]);

        $cart = app(CartService::class)->getOrCreateCart($customer);
        CartGiftClaim::query()->create([
            'cart_id' => $cart->id,
            'cart_gift_rule_id' => $rule->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'threshold_paise_snapshot' => 10000,
            'status' => 'claimed',
        ]);

        $this->expectException(ValidationException::class);
        app(CartGiftService::class)->deleteRule($admin, $rule);
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeGiftProduct(string $name, string $slug): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'gift-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );
        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'GFT-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'actual_price_paise' => 2500,
            'selling_price_paise' => 2000,
            'is_active' => true,
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => 2000,
            'actual_price_paise' => 2500,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }
}
