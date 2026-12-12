<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Coupons\Index as CouponsIndex;
use App\Livewire\Admin\Deals\Index as DealsIndex;
use App\Livewire\Admin\DeliveryInstructions\Index as DeliveryInstructionsIndex;
use App\Livewire\Admin\LastMinuteAdditions\Index as LastMinuteAdditionsIndex;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\DealCampaign;
use App\Models\DeliveryInstructionOption;
use App\Models\LastMinuteAddition;
use App\Models\Product;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase10AdminWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $orderManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->orderManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->orderManager->assignRole(AdminRole::OrderManager->value);
    }

    public function test_role_seeder_is_additive_and_preserves_existing_role_permissions(): void
    {
        $adminRole = Role::findByName(AdminRole::Admin->value, 'web');
        $extra = Permission::findOrCreate('phase10.test.extra', 'web');
        $adminRole->givePermissionTo($extra);

        $before = $adminRole->permissions()->pluck('name')->sort()->values()->all();

        $this->seed(RoleSeeder::class);

        $adminRole->refresh();
        $after = $adminRole->permissions()->pluck('name')->sort()->values()->all();

        $this->assertContains('phase10.test.extra', $after);
        $this->assertSame($before, $after);
        $this->assertContains('coupons.manage', PermissionRegistry::defaultRolePermissions()[AdminRole::Admin->value]);
        $this->assertTrue($this->admin->can('coupons.manage'));
        $this->assertTrue($this->admin->can('orders.admin-adjustments'));
        $this->assertTrue($this->orderManager->can('coupons.view'));
        $this->assertFalse($this->orderManager->can('deals.manage'));
    }

    public function test_coupon_edit_deactivate_and_history_via_livewire(): void
    {
        $coupon = Coupon::query()->create([
            'title' => 'Welcome',
            'code' => 'WELCOME10',
            'application_mode' => 'manual',
            'discount_type' => 'fixed',
            'discount_value_paise' => 1000,
            'eligibility_scope' => 'all_products',
            'is_active' => true,
            'priority' => 100,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->call('startEdit', $coupon->id)
            ->assertSet('editingCouponId', $coupon->id)
            ->set('title', 'Welcome Updated')
            ->set('discountValueRupees', '15.00')
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $coupon->refresh();
        $this->assertSame('Welcome Updated', $coupon->title);
        $this->assertSame(1500, $coupon->discount_value_paise);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->call('toggleActive', $coupon->id)
            ->call('viewHistory', $coupon->id)
            ->assertSet('historyCouponId', $coupon->id);

        $this->assertFalse($coupon->fresh()->is_active);

        Livewire::actingAs($this->orderManager)
            ->test(CouponsIndex::class)
            ->call('toggleActive', $coupon->id)
            ->assertForbidden();
    }

    public function test_coupon_product_and_category_multi_select_eligibility_workflows(): void
    {
        $productA = $this->makeProduct(5000);
        $productB = $this->makeProduct(6000);
        $categoryA = Category::query()->create([
            'name' => 'Leafy '.uniqid(),
            'slug' => 'leafy-'.uniqid(),
            'is_active' => true,
        ]);
        $categoryB = Category::query()->create([
            'name' => 'Root '.uniqid(),
            'slug' => 'root-'.uniqid(),
            'is_active' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Multi Product')
            ->set('applicationMode', 'manual')
            ->set('code', 'MULTI-P')
            ->set('discountType', 'fixed')
            ->set('discountValueRupees', '10')
            ->set('eligibilityScope', 'selected_products')
            ->call('addProduct', $productA->id)
            ->call('addProduct', $productB->id)
            ->assertSet('selectedProductIds', [$productA->id, $productB->id])
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $productCoupon = Coupon::query()->where('code', 'MULTI-P')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$productA->id, $productB->id],
            $productCoupon->products()->pluck('products.id')->all(),
        );

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Multi Category')
            ->set('applicationMode', 'manual')
            ->set('code', 'MULTI-C')
            ->set('discountType', 'fixed')
            ->set('discountValueRupees', '10')
            ->set('eligibilityScope', 'selected_categories')
            ->call('addCategory', $categoryA->id)
            ->call('addCategory', $categoryB->id)
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $categoryCoupon = Coupon::query()->where('code', 'MULTI-C')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$categoryA->id, $categoryB->id],
            $categoryCoupon->categories()->pluck('categories.id')->all(),
        );

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Combined Offer')
            ->set('applicationMode', 'manual')
            ->set('code', 'COMBINED1')
            ->set('discountType', 'fixed')
            ->set('discountValueRupees', '12')
            ->set('eligibilityScope', 'combined')
            ->call('addProduct', $productA->id)
            ->call('addCategory', $categoryA->id)
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $combined = Coupon::query()->where('code', 'COMBINED1')->with(['products', 'categories'])->firstOrFail();
        $this->assertSame([$productA->id], $combined->products->pluck('id')->all());
        $this->assertSame([$categoryA->id], $combined->categories->pluck('id')->all());

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->call('startEdit', $combined->id)
            ->assertSet('selectedProductIds', [$productA->id])
            ->assertSet('selectedCategoryIds', [$categoryA->id])
            ->call('addProduct', $productB->id)
            ->set('title', 'Combined Offer Updated')
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $combined->refresh();
        $this->assertSame('Combined Offer Updated', $combined->title);
        $this->assertEqualsCanonicalizing(
            [$productA->id, $productB->id],
            $combined->products()->pluck('products.id')->all(),
        );

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('eligibilityScope', 'combined')
            ->call('addProduct', $productA->id)
            ->call('addCategory', $categoryA->id)
            ->assertSet('selectedProductIds', [$productA->id])
            ->assertSet('selectedCategoryIds', [$categoryA->id])
            ->set('eligibilityScope', 'selected_products')
            ->assertSet('selectedProductIds', [$productA->id])
            ->assertSet('selectedCategoryIds', [])
            ->set('eligibilityScope', 'all_products')
            ->assertSet('selectedProductIds', [])
            ->assertSet('selectedCategoryIds', []);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Auto Offer')
            ->set('applicationMode', 'automatic')
            ->set('discountType', 'percentage')
            ->set('discountRatePercent', '5')
            ->set('eligibilityScope', 'all_products')
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $auto = Coupon::query()->where('title', 'Auto Offer')->firstOrFail();
        $this->assertStringStartsWith('NB-FRESH-', (string) $auto->code);
        $this->assertSame('automatic', $auto->application_mode?->value);
    }

    public function test_deal_create_persists_campaign_and_product_deal(): void
    {
        $product = $this->makeProduct(12000);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Evening Deal')
            ->set('productId', (string) $product->id)
            ->set('dealPriceRupees', '95.00')
            ->set('isActive', true)
            ->call('saveCampaign')
            ->assertHasNoErrors();

        $campaign = DealCampaign::query()->where('title', 'Evening Deal')->firstOrFail();
        $this->assertTrue($campaign->is_active);
        $this->assertNotNull($campaign->starts_at);
        $this->assertNotNull($campaign->ends_at);

        $row = $campaign->products()->firstOrFail();
        $this->assertSame($product->id, $row->product_id);
        $this->assertSame(9500, $row->deal_price_paise);
        $this->assertSame(12000, $row->regular_price_paise);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->assertSee('Evening Deal')
            ->assertDontSee('No deal campaigns yet.');
    }

    public function test_deal_create_surfaces_service_validation_errors(): void
    {
        $product = $this->makeProduct(12000);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Too Expensive')
            ->set('productId', (string) $product->id)
            ->set('dealPriceRupees', '120.00')
            ->call('saveCampaign')
            ->assertHasErrors(['dealPriceRupees']);

        $this->assertDatabaseMissing('deal_campaigns', ['title' => 'Too Expensive']);
    }

    public function test_deal_create_requires_product_and_lists_after_reload(): void
    {
        $product = $this->makeProduct(15000);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Missing Product Deal')
            ->set('productId', '')
            ->set('dealPriceRupees', '99.00')
            ->call('saveCampaign')
            ->assertHasErrors(['productId']);

        $this->assertDatabaseMissing('deal_campaigns', ['title' => 'Missing Product Deal']);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Reload Deal')
            ->set('productId', (string) $product->id)
            ->set('dealPriceRupees', '110.00')
            ->set('isActive', true)
            ->call('saveCampaign')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('deal_campaigns', ['title' => 'Reload Deal', 'is_active' => 1]);
        $this->assertDatabaseHas('deal_campaign_products', [
            'product_id' => $product->id,
            'deal_price_paise' => 11000,
        ]);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->assertSee('Reload Deal')
            ->assertDontSee('No deal campaigns yet.');
    }

    public function test_deal_edit_deactivate_and_product_inspect(): void
    {
        $product = $this->makeProduct(12000);

        $campaign = DealCampaign::query()->create([
            'title' => 'Lunch',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
            'display_order' => 1,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
        $campaign->products()->create([
            'product_id' => $product->id,
            'regular_price_paise' => 12000,
            'deal_price_paise' => 9000,
            'is_active' => true,
            'display_order' => 1,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->call('startEdit', $campaign->id)
            ->set('title', 'Lunch Updated')
            ->set('dealPriceRupees', '85.00')
            ->call('saveCampaign')
            ->assertHasNoErrors();

        $this->assertSame('Lunch Updated', $campaign->fresh()->title);
        $this->assertSame(8500, $campaign->products()->first()->deal_price_paise);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->call('inspectProducts', $campaign->id)
            ->assertSet('inspectingCampaignId', $campaign->id)
            ->call('toggleActive', $campaign->id);

        $this->assertFalse($campaign->fresh()->is_active);
    }

    public function test_lma_and_delivery_instruction_edit_reorder_deactivate(): void
    {
        $productA = $this->makeProduct(5000);
        $productB = $this->makeProduct(6000);

        $lmaA = LastMinuteAddition::query()->create([
            'product_id' => $productA->id,
            'display_order' => 1,
            'is_active' => true,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
        $lmaB = LastMinuteAddition::query()->create([
            'product_id' => $productB->id,
            'display_order' => 2,
            'is_active' => true,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        Livewire::actingAs($this->admin)
            ->test(LastMinuteAdditionsIndex::class)
            ->call('startEdit', $lmaA->id)
            ->set('isActive', false)
            ->call('saveAddition')
            ->assertHasNoErrors()
            ->call('moveOrder', $lmaB->id, 'up');

        $this->assertFalse($lmaA->fresh()->is_active);
        $this->assertSame(1, $lmaB->fresh()->display_order);
        $this->assertSame(2, $lmaA->fresh()->display_order);

        $optA = DeliveryInstructionOption::query()->create([
            'label' => 'Door',
            'code' => 'door',
            'display_order' => 1,
            'is_active' => true,
            'allows_custom_text' => false,
        ]);
        $optB = DeliveryInstructionOption::query()->create([
            'label' => 'Call',
            'code' => 'call',
            'display_order' => 2,
            'is_active' => true,
            'allows_custom_text' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test(DeliveryInstructionsIndex::class)
            ->call('startEdit', $optA->id)
            ->set('label', 'Leave at door')
            ->call('saveOption')
            ->assertHasNoErrors()
            ->call('toggleActive', $optB->id)
            ->call('moveOrder', $optB->id, 'up');

        $this->assertSame('Leave at door', $optA->fresh()->label);
        $this->assertFalse($optB->fresh()->is_active);
        $this->assertSame(1, $optB->fresh()->display_order);
    }

    private function makeProduct(int $sellingPricePaise): Product
    {
        $category = Category::query()->create([
            'name' => 'Admin Cat '.uniqid(),
            'slug' => 'admin-cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Admin Product '.uniqid(),
            'slug' => 'admin-product-'.uniqid(),
            'sku' => 'ADMIN-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellingPricePaise + 1000,
            'selling_price_paise' => $sellingPricePaise,
            'is_active' => true,
        ]);
    }
}
