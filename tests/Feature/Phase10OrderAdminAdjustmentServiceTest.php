<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderAdminAdjustmentStatus;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderAdminAdjustment;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderAdminDiscountAdjustmentService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase10OrderAdminAdjustmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderAdminDiscountAdjustmentService $adjustments;

    private User $admin;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->adjustments = app(OrderAdminDiscountAdjustmentService::class);
        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
        $this->actingAs($this->admin);

        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $serviceArea = ServiceArea::query()->create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Indiranagar Zone',
            'pincode' => '560038',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Store Alpha',
            'contact_person' => 'Manager A',
            'mobile_number' => '9876543201',
            'address' => '100 Market St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$serviceArea->id]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $customer = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-'.uniqid(),
        ]);
        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Ravi Kumar',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $cat = Category::query()->create(['name' => 'Meat', 'slug' => 'meat-adj', 'is_active' => true]);
        $product = Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Country Chicken',
            'slug' => 'country-chicken-adj',
            'sku' => 'NB-CHK-ADJ',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 120000,
            'selling_price_paise' => 110000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock($this->admin, $store, $product, 'opening_stock', '20', 'Initial');

        $this->order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $customer->id,
            'customer_address_id' => $address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $product->id, 'quantity' => '2']],
        ]);
    }

    public function test_apply_allocates_across_items_and_updates_payable(): void
    {
        $beforePayable = (int) $this->order->payable_amount_paise;

        $adjustment = $this->adjustments->apply($this->admin, $this->order, 5000, 'Goodwill courtesy');

        $this->assertSame(OrderAdminAdjustmentStatus::Active, $adjustment->status);
        $this->assertSame(5000, $adjustment->amount_paise);
        $this->assertSame(5000, $adjustment->allocations->sum('amount_paise'));

        $order = $this->order->fresh('items');
        $this->assertSame(5000, (int) $order->admin_adjustment_paise);
        $this->assertSame($beforePayable - 5000, (int) $order->payable_amount_paise);
        $this->assertSame(5000, (int) $order->items->sum('admin_adjustment_paise'));
        $this->assertSame((int) $order->admin_adjustment_paise, (int) $order->items->sum('admin_adjustment_paise'));
        // Delivery-failure refunds use merchandiseNetPaise(), which must subtract admin adjustments.
        $this->assertSame(
            max(0, (int) $order->subtotal_paise - (int) $order->discount_paise - 5000),
            $order->merchandiseNetPaise(),
        );
    }

    public function test_rejects_amount_above_remaining_allocatable(): void
    {
        $basis = (int) $this->order->fresh('items')->items->sum(
            fn ($item): int => (int) ($item->net_line_paise ?? $item->line_subtotal_paise) - (int) $item->admin_adjustment_paise
        );

        $this->expectException(ValidationException::class);

        $this->adjustments->apply($this->admin, $this->order, $basis + 1, 'Too large');
    }

    public function test_void_restores_rollups_and_keeps_history(): void
    {
        $adjustment = $this->adjustments->apply($this->admin, $this->order, 4000, 'Promo');
        $beforePayable = (int) $this->order->fresh()->payable_amount_paise;

        $voided = $this->adjustments->void($this->admin, $adjustment, 'Entered by mistake');

        $this->assertSame(OrderAdminAdjustmentStatus::Voided, $voided->status);
        $this->assertSame(1, OrderAdminAdjustment::query()->count());
        $this->assertSame(1, $voided->allocations()->count());

        $order = $this->order->fresh('items');
        $this->assertSame(0, (int) $order->admin_adjustment_paise);
        $this->assertSame(0, (int) $order->items->sum('admin_adjustment_paise'));
        $this->assertSame($beforePayable + 4000, (int) $order->payable_amount_paise);
    }

    public function test_blocks_while_payment_in_flight(): void
    {
        $this->order->update(['payment_status' => OrderPaymentStatus::Pending]);

        $this->expectException(ValidationException::class);

        $this->adjustments->apply($this->admin, $this->order->fresh(), 1000, 'Blocked');
    }

    public function test_blocks_when_payment_record_initiated(): void
    {
        OrderPayment::query()->create([
            'payment_reference' => 'PAY-ADJ-'.uniqid(),
            'order_id' => $this->order->id,
            'payment_method' => 'upi',
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Initiated->value,
            'expected_amount_paise' => $this->order->payable_amount_paise,
            'idempotency_key' => 'adj-block-'.uniqid(),
            'payload_hash' => hash('sha256', 'adj-block'),
            'created_by' => $this->admin->id,
        ]);

        $this->expectException(ValidationException::class);

        $this->adjustments->apply($this->admin, $this->order->fresh(), 1000, 'Blocked by payment row');
    }

    public function test_blocks_after_capture(): void
    {
        $this->order->update(['payment_status' => OrderPaymentStatus::Paid]);

        $this->expectException(ValidationException::class);

        $this->adjustments->apply($this->admin, $this->order->fresh(), 1000, 'Too late');
    }
}
