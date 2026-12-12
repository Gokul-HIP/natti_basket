<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Coupons\Index as CouponsIndex;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use App\Services\CouponAdminService;
use App\Services\PromotionSelectionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Phase10AutomaticCouponCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CouponAdminService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
        $this->actingAs($this->admin);
        $this->service = app(CouponAdminService::class);
    }

    public function test_manual_create_requires_admin_code_and_rejects_duplicates(): void
    {
        try {
            $this->service->create($this->admin, [
                'title' => 'Manual Missing',
                'code' => null,
                'application_mode' => CouponApplicationMode::Manual->value,
                'discount_type' => CouponDiscountType::Fixed->value,
                'discount_value_paise' => 1000,
                'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            ]);
            $this->fail('Expected ValidationException for missing manual code');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }

        $first = $this->service->create($this->admin, [
            'title' => 'Manual OK',
            'code' => 'save10',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $this->assertSame('SAVE10', $first->code);

        try {
            $this->service->create($this->admin, [
                'title' => 'Manual Dup',
                'code' => 'SAVE10',
                'application_mode' => CouponApplicationMode::Manual->value,
                'discount_type' => CouponDiscountType::Fixed->value,
                'discount_value_paise' => 2000,
                'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            ]);
            $this->fail('Expected ValidationException for duplicate manual code');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }
    }

    public function test_automatic_create_generates_unique_nb_auto_codes(): void
    {
        $first = $this->service->create($this->admin, [
            'title' => 'Auto A',
            'code' => 'CLIENT-SUPPLIED',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 10,
        ]);
        $second = $this->service->create($this->admin, [
            'title' => 'Auto B',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 2000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 20,
        ]);

        $this->assertStringStartsWith('NB-FRESH-', (string) $first->code);
        $this->assertStringStartsWith('NB-FRESH-', (string) $second->code);
        $this->assertNotSame('CLIENT-SUPPLIED', $first->code);
        $this->assertNotSame($first->code, $second->code);
    }

    public function test_manual_edit_preserves_and_allows_code_change(): void
    {
        $coupon = $this->service->create($this->admin, [
            'title' => 'Manual Edit',
            'code' => 'OLDCODE',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $preserved = $this->service->update($this->admin, $coupon, [
            'title' => 'Manual Edit Updated',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);
        $this->assertSame('OLDCODE', $preserved->code);
        $this->assertSame('Manual Edit Updated', $preserved->title);

        $changed = $this->service->update($this->admin, $preserved, [
            'title' => 'Manual Edit Updated',
            'code' => 'newcode',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);
        $this->assertSame('NEWCODE', $changed->code);
    }

    public function test_automatic_edit_preserves_code_and_backfills_legacy_null(): void
    {
        $coupon = $this->service->create($this->admin, [
            'title' => 'Auto Preserve',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);
        $original = $coupon->code;

        $updated = $this->service->update($this->admin, $coupon, [
            'title' => 'Auto Preserve Edited',
            'code' => 'SHOULD-IGNORE',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);
        $this->assertSame($original, $updated->code);

        $legacy = Coupon::query()->create([
            'code' => null,
            'title' => 'Legacy Auto Null',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 5,
            'is_active' => true,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $backfilled = $this->service->update($this->admin, $legacy, [
            'title' => 'Legacy Auto Null Edited',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 5,
            'is_active' => true,
        ]);

        $this->assertStringStartsWith('NB-FRESH-', (string) $backfilled->code);
        $this->assertSame('Legacy Auto Null Edited', $backfilled->title);
    }

    public function test_mode_switching_manual_to_automatic_and_automatic_to_manual(): void
    {
        $manual = $this->service->create($this->admin, [
            'title' => 'Switch Me',
            'code' => 'MANUAL1',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $asAuto = $this->service->update($this->admin, $manual, [
            'title' => 'Switch Me Auto',
            'code' => 'MANUAL1',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $this->assertSame(CouponApplicationMode::Automatic, $asAuto->application_mode);
        $this->assertStringStartsWith('NB-FRESH-', (string) $asAuto->code);
        $this->assertNotSame('MANUAL1', $asAuto->code);
        $autoCode = $asAuto->code;

        try {
            $this->service->update($this->admin, $asAuto, [
                'title' => 'Switch Me Manual Again',
                'code' => $autoCode,
                'application_mode' => CouponApplicationMode::Manual->value,
                'discount_type' => CouponDiscountType::Fixed->value,
                'discount_value_paise' => 1500,
                'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            ]);
            $this->fail('Expected ValidationException when reusing automatic code as manual');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }

        $asManual = $this->service->update($this->admin, $asAuto->fresh(), [
            'title' => 'Switch Me Manual Again',
            'code' => 'FRESHMAN',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $this->assertSame(CouponApplicationMode::Manual, $asManual->application_mode);
        $this->assertSame('FRESHMAN', $asManual->code);
    }

    public function test_livewire_manual_and_automatic_create_edit_and_mode_switch(): void
    {
        $product = $this->makeProduct(8000);
        $category = Category::query()->create([
            'name' => 'Auto Cat '.uniqid(),
            'slug' => 'auto-cat-'.uniqid(),
            'is_active' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Manual Needs Code')
            ->set('applicationMode', 'manual')
            ->set('code', '')
            ->set('discountType', 'fixed')
            ->set('discountValueRupees', '10')
            ->set('eligibilityScope', 'all_products')
            ->call('saveCoupon')
            ->assertHasErrors(['code']);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Livewire Manual')
            ->set('applicationMode', 'manual')
            ->set('code', 'LW-MAN-1')
            ->set('discountType', 'fixed')
            ->set('discountValueRupees', '10')
            ->set('eligibilityScope', 'all_products')
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $manual = Coupon::query()->where('title', 'Livewire Manual')->firstOrFail();
        $this->assertSame('LW-MAN-1', $manual->code);

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->set('title', 'Livewire Auto Products')
            ->set('applicationMode', 'manual')
            ->set('code', 'SHOULD-CLEAR')
            ->set('applicationMode', 'automatic')
            ->assertSet('code', '')
            ->set('discountType', 'fixed')
            ->set('discountValueRupees', '15')
            ->set('eligibilityScope', 'selected_products')
            ->call('addProduct', $product->id)
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $auto = Coupon::query()->where('title', 'Livewire Auto Products')->firstOrFail();
        $this->assertStringStartsWith('NB-FRESH-', (string) $auto->code);
        $this->assertSame([$product->id], $auto->products()->pluck('products.id')->all());

        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->call('startEdit', $auto->id)
            ->assertSet('applicationMode', 'automatic')
            ->assertSet('code', $auto->code)
            ->set('applicationMode', 'manual')
            ->assertSet('code', '')
            ->set('code', 'LW-FROM-AUTO')
            ->set('title', 'Livewire From Auto')
            ->set('eligibilityScope', 'combined')
            ->call('addProduct', $product->id)
            ->call('addCategory', $category->id)
            ->call('saveCoupon')
            ->assertHasNoErrors();

        $switched = $auto->fresh();
        $this->assertSame('manual', $switched->application_mode?->value);
        $this->assertSame('LW-FROM-AUTO', $switched->code);
    }

    public function test_created_automatic_coupon_is_selectable_by_promotion_engine(): void
    {
        $product = $this->makeProduct(10000);

        $coupon = $this->service->create($this->admin, [
            'title' => 'Selectable Auto',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1500,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts->value,
            'product_ids' => [$product->id],
            'priority' => 5,
            'is_active' => true,
        ]);

        $this->assertStringStartsWith('NB-FRESH-', (string) $coupon->code);

        $selection = app(PromotionSelectionService::class)->selectWinner(
            [[
                'product_id' => $product->id,
                'category_id' => (int) $product->category_id,
                'regular_line_subtotal_paise' => 10000,
                'is_deal' => false,
            ]],
            null,
            [$coupon->fresh(['products', 'categories'])],
        );

        $this->assertNotNull($selection['winner']);
        $this->assertSame($coupon->id, $selection['winner']->id);
        $this->assertSame(1500, $selection['calculation']['total_discount_paise']);
    }

    public function test_manual_coupon_applies_via_entered_admin_code(): void
    {
        $product = $this->makeProduct(10000);

        $coupon = $this->service->create($this->admin, [
            'title' => 'Selectable Manual',
            'code' => 'ADMIN50',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1200,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'is_active' => true,
        ]);

        $this->assertSame('ADMIN50', $coupon->code);

        $selection = app(PromotionSelectionService::class)->selectWinner(
            [[
                'product_id' => $product->id,
                'category_id' => (int) $product->category_id,
                'regular_line_subtotal_paise' => 10000,
                'is_deal' => false,
            ]],
            $coupon->fresh(['products', 'categories']),
            [],
        );

        $this->assertNotNull($selection['winner']);
        $this->assertSame($coupon->id, $selection['winner']->id);
        $this->assertSame(1200, $selection['calculation']['total_discount_paise']);
    }

    private function makeProduct(int $sellingPricePaise): Product
    {
        $category = Category::query()->create([
            'name' => 'Auto Prod Cat '.uniqid(),
            'slug' => 'auto-prod-cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Auto Product '.uniqid(),
            'slug' => 'auto-product-'.uniqid(),
            'sku' => 'AUTO-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellingPricePaise + 1000,
            'selling_price_paise' => $sellingPricePaise,
            'is_active' => true,
        ]);
    }
}
