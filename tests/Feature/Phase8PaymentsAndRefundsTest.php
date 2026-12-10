<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliveryFailureReason;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryFailureRefundPolicy;
use App\Models\LocalStore;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\DeliveryFailureRefundPolicyService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase8PaymentsAndRefundsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $accountsStaff;

    private LocalStore $store;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->accountsStaff = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->accountsStaff->assignRole(AdminRole::AccountsStaff->value);

        $city = City::create(['name' => 'Mysuru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Gokulam', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Gokulam Zone',
            'pincode' => '570002',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $this->store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Mysuru Store',
            'contact_person' => 'Mysuru Manager',
            'mobile_number' => '9876543203',
            'address' => '10 Palace Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_orders' => true,
        ], [$serviceArea->id]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-'.uniqid()]);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Asha',
            'recipient_mobile' => '9988776655',
            'address_line_1' => '2nd Main',
            'pincode' => '570002',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Poultry', 'slug' => 'poultry', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Naati Chicken',
            'slug' => 'naati-chicken',
            'sku' => 'NB-NC-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 65000,
            'selling_price_paise' => 60000,
            'is_active' => true,
        ]);
    }

    public function test_payment_succeeds_but_reservation_fails_triggers_automatic_refund_request(): void
    {
        // Only 1 kg in stock, order requests 2 kg
        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '1', 'Low stock');

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        $payment = app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'pay-shortage-1');
        $order->refresh();

        $this->assertSame(OrderPaymentRecordStatus::Paid, $payment->status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Placed, $order->order_status);
        $this->assertSame(OrderReservationStatus::Unreserved, $order->reservation_status);

        $this->assertDatabaseHas('inventory_reservation_events', [
            'order_id' => $order->id,
            'event_type' => 'reservation_failed',
        ]);

        $refund = OrderRefund::where('order_id', $order->id)->first();
        $this->assertNotNull($refund);
        $this->assertSame(OrderRefundStatus::Pending, $refund->status);
        $this->assertSame('reservation_failure', $refund->trigger_type);
        $this->assertSame(120000, $refund->amount_paise);

        // Admin CANNOT approve refunds (only AccountsStaff or Super Admin)
        $this->assertFalse($this->admin->can('refunds.approve'));
        try {
            app(OrderRefundService::class)->approveAndProcessRefund($this->admin, $refund);
            $this->fail('Admin must not be allowed to approve refunds.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // AccountsStaff CAN approve & process
        $processed = app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::Processed, $processed->status);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_payment_idempotency_replay_mismatch_and_single_paid_constraint(): void
    {
        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '10', 'Stock');

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        $svc = app(OrderPaymentService::class);
        $first = $svc->processPayment($this->admin, $order, OrderPaymentMethod::Card, 'same-key-1');
        $replay = $svc->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Card, 'same-key-1');
        $this->assertSame($first->id, $replay->id);
        $this->assertSame(1, OrderPayment::where('order_id', $order->id)->count());

        // Different payload with same key -> ValidationException
        try {
            $svc->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Upi, 'same-key-1');
            $this->fail('Expected ValidationException on idempotency payload mismatch.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('idempotency_key', $e->errors());
        }

        // New idempotency key on already Paid order is blocked cleanly without hitting DB unique error
        try {
            $svc->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Upi, 'new-key-after-paid');
            $this->fail('Expected ValidationException on second capture attempt.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }

        // DB generated column op_paid_order_unique prevents two paid rows for same order
        $this->expectException(QueryException::class);
        OrderPayment::create([
            'payment_reference' => 'NB-PAY-99999',
            'order_id' => $order->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => 120000,
            'captured_amount_paise' => 120000,
            'idempotency_key' => 'direct-dup-paid',
            'payload_hash' => str_repeat('a', 64),
        ]);
    }

    public function test_payment_amount_mismatch_and_refund_retry_and_uncertain_reconciliation(): void
    {
        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '10', 'Stock');

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        $paymentSvc = app(OrderPaymentService::class);
        $refundSvc = app(OrderRefundService::class);

        // Simulate amount mismatch (captured 110000 != expected 120000)
        $mismatchPayment = $paymentSvc->processPayment($this->admin, $order, OrderPaymentMethod::Netbanking, 'pay-mismatch-1', [
            'simulate' => 'mismatch',
            'captured_amount_paise' => 110000,
        ]);

        $this->assertSame(OrderPaymentRecordStatus::ReconciliationRequired, $mismatchPayment->status);
        $this->assertSame(OrderPaymentStatus::ReconciliationRequired, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::PendingPayment, $order->fresh()->order_status);

        // Admin cannot reconcile payment mismatch
        try {
            $paymentSvc->reconcilePaymentMismatch($this->admin, $mismatchPayment, 'refund_captured', 'Admin attempt');
            $this->fail('Admin must not have payments.reconcile.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // AccountsStaff reconciles via refund_captured
        $paymentSvc->reconcilePaymentMismatch($this->accountsStaff, $mismatchPayment, 'refund_captured', 'Short capture refund');
        $refund = OrderRefund::where('order_id', $order->id)->firstOrFail();

        // Simulate failed refund -> retry reuses SAME row
        $failedRefund = $refundSvc->approveAndProcessRefund($this->accountsStaff, $refund, ['simulate' => 'failed']);
        $this->assertSame(OrderRefundStatus::Failed, $failedRefund->status);
        $this->assertSame(1, $failedRefund->retry_count);

        // Retry hits uncertain timeout -> reconciliation_required blocks blind retry
        $uncertainRefund = $refundSvc->approveAndProcessRefund($this->accountsStaff, $failedRefund, ['simulate' => 'uncertain']);
        $this->assertSame($refund->id, $uncertainRefund->id);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $uncertainRefund->status);
        $this->assertSame(2, $uncertainRefund->retry_count);

        try {
            $refundSvc->approveAndProcessRefund($this->accountsStaff, $uncertainRefund);
            $this->fail('Expected ValidationException blocking blind retry on uncertain refund.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('refund', $e->errors());
        }

        // Reconcile uncertain refund via gateway query -> processed
        $reconciled = $refundSvc->reconcileUncertainRefund($this->accountsStaff, $uncertainRefund);
        $this->assertSame(OrderRefundStatus::Processed, $reconciled->status);
    }

    public function test_delivery_failure_refund_policy_configuration_and_permissions(): void
    {
        $policySvc = app(DeliveryFailureRefundPolicyService::class);
        $this->assertCount(6, $policySvc->allPolicies());

        foreach ([
            DeliveryFailureReason::StoreDamaged->value => 100,
            DeliveryFailureReason::DeliveryPartnerDelay->value => 100,
            DeliveryFailureReason::ShortExpiry->value => 100,
            DeliveryFailureReason::CustomerUnavailable->value => 0,
            DeliveryFailureReason::CustomerRefused->value => 0,
            DeliveryFailureReason::AddressIssue->value => 0,
        ] as $reason => $expectedPct) {
            $row = DeliveryFailureRefundPolicy::where('failure_reason', $reason)->firstOrFail();
            $this->assertSame($expectedPct, $row->refund_percentage);
        }

        $policy = DeliveryFailureRefundPolicy::where('failure_reason', DeliveryFailureReason::CustomerRefused->value)->firstOrFail();
        $this->assertSame(0, $policy->refund_percentage);

        // AccountsStaff cannot manage refund policies
        try {
            $policySvc->updatePolicy($this->accountsStaff, $policy, 50, true, 'Unauthorized');
            $this->fail('Expected AuthorizationException.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // Admin CAN update refund policies
        $updated = $policySvc->updatePolicy($this->admin, $policy, 25, true, 'Partial refund policy');
        $this->assertSame(25, $updated->refund_percentage);
        $this->assertSame(25, $policySvc->percentageForFailureReason(DeliveryFailureReason::CustomerRefused));
    }

    public function test_failed_payment_can_retry_with_new_key_and_pending_attempt_resumes_safely(): void
    {
        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '10', 'Stock');

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);

        $svc = app(OrderPaymentService::class);

        // 1. Failed payment -> new attempt with new key succeeds
        $failed = $svc->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'fail-first', ['simulate' => 'failed']);
        $this->assertSame(OrderPaymentRecordStatus::Failed, $failed->status);

        // 2. Pending payment creates attempt #2, then resuming with new key reuses attempt #2
        $pending = $svc->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Card, 'pend-second', ['simulate' => 'pending']);
        $this->assertSame(OrderPaymentRecordStatus::Pending, $pending->status);
        $this->assertSame(2, OrderPayment::where('order_id', $order->id)->count());

        $resumedPaid = $svc->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Card, 'resume-paid', ['simulate' => 'paid']);
        $this->assertSame($pending->id, $resumedPaid->id);
        $this->assertSame(OrderPaymentRecordStatus::Paid, $resumedPaid->status);
        $this->assertSame(2, OrderPayment::where('order_id', $order->id)->count());
    }
}
