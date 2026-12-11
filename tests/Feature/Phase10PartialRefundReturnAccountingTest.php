<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderMerchandiseRefundAccounting;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase10PartialRefundReturnAccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private mixed $order;

    private OrderItem $item;

    private OrderRefundService $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
        $this->admin->givePermissionTo(['refunds.approve', 'refunds.create', 'refunds.view']);
        $this->actingAs($this->admin);
        $this->refunds = app(OrderRefundService::class);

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
            'name' => 'Store Refund',
            'contact_person' => 'Manager',
            'mobile_number' => '9876543288',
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
            'recipient_name' => 'Ravi',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $cat = Category::query()->create(['name' => 'Refund Cat', 'slug' => 'refund-'.uniqid(), 'is_active' => true]);
        $product = Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Refund Product',
            'slug' => 'refund-prod-'.uniqid(),
            'sku' => 'REF-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 120000,
            'selling_price_paise' => 100000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock($this->admin, $store, $product, 'opening_stock', '50', 'Initial');

        $this->order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $customer->id,
            'customer_address_id' => $address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $product->id, 'quantity' => '2']],
        ]);

        app(OrderPaymentService::class)->processPayment(
            $this->admin,
            $this->order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-refund-acct-'.uniqid(),
        );

        $this->order = $this->order->fresh('items');
        $this->item = $this->order->items->first();
        $this->assertSame(OrderPaymentStatus::Paid, $this->order->payment_status);
    }

    public function test_multiple_partial_refunds_consume_item_merchandise_without_over_refund(): void
    {
        $first = $this->refunds->requestRefund(
            $this->admin,
            $this->order,
            50000,
            'Partial 1',
            'manual',
            'partial-1-'.uniqid(),
            true,
            [['order_item_id' => $this->item->id, 'amount_paise' => 50000, 'qty_milli' => 500]],
        );

        $this->item->refresh();
        $this->assertSame(50000, $this->item->refunded_merchandise_paise);
        $this->assertSame(500, $this->item->refunded_qty_milli);
        $this->assertSame(1, $first->allocations()->count());

        $remaining = $this->item->fresh()->refundableMerchandisePaise();
        $second = $this->refunds->requestRefund(
            $this->admin,
            $this->order->fresh(),
            $remaining,
            'Partial 2',
            'manual',
            'partial-2-'.uniqid(),
            true,
            [['order_item_id' => $this->item->id, 'amount_paise' => $remaining, 'qty_milli' => $this->item->fresh()->remainingRefundableQtyMilli()]],
        );

        $this->item->refresh();
        $this->assertSame($this->item->merchandiseNetPaise(), $this->item->refunded_merchandise_paise);
        $this->assertSame($this->item->orderedQtyMilli(), $this->item->refunded_qty_milli);
        $this->assertSame(OrderRefundStatus::Pending, $second->status);
        $this->assertSame(0, $this->item->refundableMerchandisePaise());

        try {
            $this->refunds->requestRefund(
                $this->admin,
                $this->order->fresh(),
                1000,
                'Over',
                'manual',
                'partial-over-'.uniqid(),
                true,
                [['order_item_id' => $this->item->id, 'amount_paise' => 1000, 'qty_milli' => 1]],
            );
            $this->fail('Expected over-refund ValidationException');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_idempotent_refund_retry_does_not_double_consume(): void
    {
        $key = 'idem-partial-'.uniqid();
        $alloc = [['order_item_id' => $this->item->id, 'amount_paise' => 25000, 'qty_milli' => 250]];

        $first = $this->refunds->requestRefund($this->admin, $this->order, 25000, 'Idem', 'manual', $key, true, $alloc);
        $replay = $this->refunds->requestRefund($this->admin, $this->order->fresh(), 25000, 'Idem', 'manual', $key, true, $alloc);

        $this->assertSame($first->id, $replay->id);
        $this->item->refresh();
        $this->assertSame(25000, $this->item->refunded_merchandise_paise);
        $this->assertSame(250, $this->item->refunded_qty_milli);
    }

    public function test_reject_refund_releases_item_merchandise_accounting(): void
    {
        $refund = $this->refunds->requestRefund(
            $this->admin,
            $this->order,
            40000,
            'Will reject',
            'manual',
            'reject-'.uniqid(),
            true,
            [['order_item_id' => $this->item->id, 'amount_paise' => 40000, 'qty_milli' => 400]],
        );

        $this->assertSame(40000, $this->item->fresh()->refunded_merchandise_paise);

        $this->refunds->rejectRefund($this->admin, $refund, 'Not needed');

        $this->item->refresh();
        $this->assertSame(0, $this->item->refunded_merchandise_paise);
        $this->assertSame(0, $this->item->refunded_qty_milli);
        $this->assertNotNull($refund->fresh()->allocations()->first()->released_at);
    }

    public function test_full_refund_after_partial_reconciles_to_captured_payable(): void
    {
        $captured = (int) $this->order->payments()->where('status', 'paid')->value('captured_amount_paise');

        $first = $this->refunds->requestRefund(
            $this->admin,
            $this->order,
            30000,
            'Partial first',
            'manual',
            'full-after-partial-a-'.uniqid(),
            true,
            [['order_item_id' => $this->item->id, 'amount_paise' => 30000]],
        );

        $second = $this->refunds->requestRefund(
            $this->admin,
            $this->order->fresh(),
            $captured - 30000,
            'Remainder',
            'manual',
            'full-after-partial-b-'.uniqid(),
        );

        $this->refunds->approveAndProcessRefund($this->admin, $first->fresh());
        $this->refunds->approveAndProcessRefund($this->admin, $second->fresh());

        $this->assertSame(OrderPaymentStatus::Refunded, $this->order->fresh()->payment_status);
        $this->assertSame(
            $this->item->merchandiseNetPaise(),
            (int) $this->item->fresh()->refunded_merchandise_paise
        );
    }

    public function test_multiple_partial_returns_consume_qty_and_block_over_return(): void
    {
        $accounting = app(OrderMerchandiseRefundAccounting::class);
        $orderedQty = $this->item->orderedQtyMilli();
        $half = intdiv($orderedQty, 2);

        $firstShare = $accounting->consumeReturnQuantity($this->item->fresh(), $half, 'lines.received_quantity');
        $this->item->refresh();
        $this->assertSame($half, $this->item->refunded_qty_milli);
        $this->assertSame($firstShare, $this->item->refunded_merchandise_paise);
        $this->assertGreaterThan(0, $firstShare);

        $secondShare = $accounting->consumeReturnQuantity($this->item->fresh(), $orderedQty - $half, 'lines.received_quantity');
        $this->item->refresh();
        $this->assertSame($orderedQty, $this->item->refunded_qty_milli);
        $this->assertSame($firstShare + $secondShare, $this->item->refunded_merchandise_paise);

        try {
            $accounting->consumeReturnQuantity($this->item->fresh(), 1, 'lines.received_quantity');
            $this->fail('Expected over-return ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines.received_quantity', $e->errors());
        }
    }

    public function test_mixed_partial_return_then_refund_shares_refundable_balance(): void
    {
        $accounting = app(OrderMerchandiseRefundAccounting::class);
        $halfQty = intdiv($this->item->orderedQtyMilli(), 2);

        $accounting->consumeReturnQuantity($this->item->fresh(), $halfQty, 'lines.received_quantity');
        $this->item->refresh();
        $remainingMerchandise = $this->item->refundableMerchandisePaise();
        $remainingQty = $this->item->remainingRefundableQtyMilli();
        $this->assertGreaterThan(0, $remainingMerchandise);
        $this->assertSame($this->item->orderedQtyMilli() - $halfQty, $remainingQty);

        $this->refunds->requestRefund(
            $this->admin,
            $this->order->fresh(),
            $remainingMerchandise,
            'After return',
            'manual',
            'mixed-after-return-'.uniqid(),
            true,
            [['order_item_id' => $this->item->id, 'amount_paise' => $remainingMerchandise, 'qty_milli' => $remainingQty]],
        );

        $this->item->refresh();
        $this->assertSame(0, $this->item->refundableMerchandisePaise());
        $this->assertSame(0, $this->item->remainingRefundableQtyMilli());
    }
}
