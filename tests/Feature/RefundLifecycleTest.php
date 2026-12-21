<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Enums\CouponRedemptionStatus;
use App\Enums\CustomerRole;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\RefundDestination;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Admin\Refunds\Index as AdminRefundsIndex;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CouponCustomerDailyRedemption;
use App\Models\CouponRedemption;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPaymentEvent;
use App\Models\OrderRefund;
use App\Models\OrderRefundEvent;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\CouponAdminService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use App\Services\SandboxPaymentGateway;
use Database\Seeders\RoleSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class RefundLifecycleTest extends TestCase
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

        $this->customer = $this->makeCustomer($city, $area, $serviceArea, '9988776655');
        $this->address = $this->customer->addresses()->firstOrFail();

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

        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '50', 'Stock');
    }

    public function test_full_refund_processes_once_and_records_history_and_audit(): void
    {
        $order = $this->paidOrder();
        $captured = $this->captured($order);

        $refund = $this->refunds()->requestRefund($this->admin, $order, $captured, 'Customer cancelled', 'manual', 'full-1');
        $this->assertSame(RefundDestination::OriginalMethod, $refund->destination);

        $processed = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);

        $this->assertSame(OrderRefundStatus::Processed, $processed->status);
        $this->assertSame($refund->refund_reference.'-a1', $processed->gateway_idempotency_key);
        $this->assertNotNull($processed->gateway_refund_id);
        $this->assertNotNull($processed->processing_started_at);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame(
            ['requested', 'processing', 'processed'],
            OrderRefundEvent::query()->where('order_refund_id', $refund->id)->orderBy('id')->pluck('event_type')->all(),
        );
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'orders.refund_requested')->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'orders.refund_processed')->count());

        $again = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $processed);
        $this->assertSame(OrderRefundStatus::Processed, $again->status);
        $this->assertSame(1, $again->retry_count);
        $this->assertSame(3, OrderRefundEvent::query()->where('order_refund_id', $refund->id)->count());
    }

    public function test_partial_refunds_accumulate_and_never_exceed_captured_amount(): void
    {
        $order = $this->paidOrder();
        $captured = $this->captured($order);

        $first = $this->refunds()->requestRefund($this->admin, $order, 50000, 'Damaged item', 'manual', 'part-1');
        $this->refunds()->approveAndProcessRefund($this->accountsStaff, $first);
        $this->assertSame(OrderPaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
        $this->assertSame($captured - 50000, $this->refunds()->refundableRemainingPaise($order));

        try {
            $this->refunds()->requestRefund($this->admin, $order->fresh(), $captured - 50000 + 1, 'Too much', 'manual', 'part-over');
            $this->fail('Over-refund must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount_paise', $e->errors());
        }

        $second = $this->refunds()->requestRefund($this->admin, $order->fresh(), $captured - 50000, 'Rest', 'manual', 'part-2');
        $this->refunds()->approveAndProcessRefund($this->accountsStaff, $second);

        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame($captured, (int) OrderRefund::query()->where('order_id', $order->id)->where('status', 'processed')->sum('amount_paise'));
        $this->assertSame(0, $this->refunds()->refundableRemainingPaise($order));
    }

    public function test_request_idempotency_key_replays_and_rejects_a_different_payload(): void
    {
        $order = $this->paidOrder();

        $first = $this->refunds()->requestRefund($this->admin, $order, 10000, 'Late delivery', 'manual', 'same-key');
        $replay = $this->refunds()->requestRefund($this->admin, $order->fresh(), 10000, 'Late delivery', 'manual', 'same-key');

        $this->assertSame($first->id, $replay->id);
        $this->assertSame(1, OrderRefund::query()->where('order_id', $order->id)->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'orders.refund_requested')->count());

        $this->expectException(ValidationException::class);
        $this->refunds()->requestRefund($this->admin, $order->fresh(), 20000, 'Late delivery', 'manual', 'same-key');
    }

    public function test_gateway_failure_keeps_amount_reserved_and_retry_uses_a_new_attempt_key(): void
    {
        $gateway = $this->fakeGateway();
        $gateway->refundScript = [
            ['status' => 'failed', 'failure_reason' => 'Insufficient balance', 'failure_code' => 'BAD_REQUEST_ERROR'],
            ['status' => 'processed', 'gateway_refund_id' => 'rfnd_retry_ok'],
        ];

        $order = $this->paidOrder();
        $captured = $this->captured($order);
        $refund = $this->refunds()->requestRefund($this->admin, $order, $captured, 'Refund', 'manual', 'fail-retry');

        $failed = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::Failed, $failed->status);
        $this->assertSame('Insufficient balance', $failed->failure_reason);
        $this->assertSame('BAD_REQUEST_ERROR', $failed->failure_code);
        $this->assertNull($failed->gateway_idempotency_key);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);

        try {
            $this->refunds()->requestRefund($this->admin, $order->fresh(), 1, 'Sneak in', 'manual', 'while-failed');
            $this->fail('A failed refund must keep its amount reserved.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount_paise', $e->errors());
        }

        $retried = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $failed);

        $this->assertSame(OrderRefundStatus::Processed, $retried->status);
        $this->assertSame('rfnd_retry_ok', $retried->gateway_refund_id);
        $this->assertSame(2, $retried->retry_count);
        $this->assertSame(2, $gateway->refundCalls);
        $this->assertSame(0, $gateway->fetchCalls);
        $this->assertSame([$refund->refund_reference.'-a1', $refund->refund_reference.'-a2'], $gateway->keys);
        $this->assertTrue(OrderRefundEvent::query()->where('order_refund_id', $refund->id)->where('event_type', 'retry_processing')->where('attempt_no', 2)->exists());
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_timeout_marks_uncertain_blocks_blind_retry_and_retry_reuses_the_existing_gateway_refund(): void
    {
        $gateway = $this->fakeGateway();
        $gateway->refundScript = ['throw'];
        $gateway->fetchScript = [
            ['status' => 'not_found'],
            ['status' => 'not_found'],
            ['status' => 'processed', 'gateway_refund_id' => 'rfnd_late_arrival'],
        ];

        $order = $this->paidOrder();
        $refund = $this->refunds()->requestRefund($this->admin, $order, $this->captured($order), 'Refund', 'manual', 'timeout-1');

        $uncertain = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $uncertain->status);
        $this->assertSame(1, $gateway->refundCalls);

        try {
            $this->refunds()->approveAndProcessRefund($this->accountsStaff, $uncertain);
            $this->fail('An uncertain refund must not be retried blindly.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('refund', $e->errors());
        }

        $stillUncertain = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $uncertain);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $stillUncertain->status, 'A recent attempt the gateway cannot find yet is not treated as failed.');

        $this->travel(OrderRefundService::UNCERTAIN_SETTLE_MINUTES + 1)->minutes();

        $notFound = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $stillUncertain);
        $this->assertSame(OrderRefundStatus::Failed, $notFound->status);
        $this->assertSame('gateway_not_found', $notFound->failure_code);
        $this->assertSame($refund->refund_reference.'-a1', $notFound->gateway_idempotency_key);

        $retried = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $notFound);

        $this->assertSame(OrderRefundStatus::Processed, $retried->status);
        $this->assertSame('rfnd_late_arrival', $retried->gateway_refund_id);
        $this->assertSame(1, $gateway->refundCalls, 'The retry adopted the gateway refund instead of sending a second one.');
        $this->assertTrue(OrderRefundEvent::query()->where('order_refund_id', $refund->id)->where('event_type', 'gateway_lookup_processed')->exists());
    }

    public function test_retry_after_confirmed_not_found_resends_with_the_same_gateway_idempotency_key(): void
    {
        $gateway = $this->fakeGateway();
        $gateway->refundScript = [['status' => 'uncertain'], ['status' => 'processed', 'gateway_refund_id' => 'rfnd_second']];
        $gateway->fetchScript = [['status' => 'not_found'], ['status' => 'not_found']];

        $order = $this->paidOrder();
        $refund = $this->refunds()->requestRefund($this->admin, $order, 10000, 'Refund', 'manual', 'same-gw-key');

        $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->travel(OrderRefundService::UNCERTAIN_SETTLE_MINUTES + 1)->minutes();
        $failed = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $refund->fresh());
        $this->assertSame(OrderRefundStatus::Failed, $failed->status);

        $processed = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $failed);

        $this->assertSame(OrderRefundStatus::Processed, $processed->status);
        $this->assertSame(2, $gateway->refundCalls);
        $this->assertSame($gateway->keys[0], $gateway->keys[1]);
    }

    public function test_uncertain_refund_reconciles_to_processed_from_the_gateway_record(): void
    {
        $gateway = $this->fakeGateway();
        $gateway->refundScript = [['status' => 'uncertain', 'failure_reason' => 'HTTP 503']];
        $gateway->fetchScript = [['status' => 'processed', 'gateway_refund_id' => 'rfnd_found']];

        $order = $this->paidOrder();
        $refund = $this->refunds()->requestRefund($this->admin, $order, $this->captured($order), 'Refund', 'manual', 'reconcile-1');

        $uncertain = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $uncertain->status);

        $reconciled = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $uncertain);

        $this->assertSame(OrderRefundStatus::Processed, $reconciled->status);
        $this->assertSame('rfnd_found', $reconciled->gateway_refund_id);
        $this->assertNotNull($reconciled->reconciled_at);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame(1, $gateway->refundCalls);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'orders.refund_reconciled')->count());
    }

    public function test_gateway_success_with_failed_local_commit_stays_processing_and_reconcile_settles_without_a_second_refund(): void
    {
        $gateway = $this->fakeGateway();
        $gateway->refundScript = [['status' => 'processed', 'gateway_refund_id' => 'rfnd_orphan']];
        $gateway->fetchScript = [['status' => 'processed', 'gateway_refund_id' => 'rfnd_orphan']];

        $order = $this->paidOrder();
        $refund = $this->refunds()->requestRefund($this->admin, $order, $this->captured($order), 'Refund', 'manual', 'orphan-1');

        $failNextSettle = true;
        Event::listen('eloquent.updating: '.OrderRefund::class, function (OrderRefund $model) use (&$failNextSettle): void {
            if ($failNextSettle && $model->status === OrderRefundStatus::Processed) {
                $failNextSettle = false;

                throw new RuntimeException('Database went away during settle.');
            }
        });

        try {
            $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
            $this->fail('The settle step should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Database went away during settle.', $e->getMessage());
        }

        $stuck = $refund->fresh();
        $this->assertSame(OrderRefundStatus::Processing, $stuck->status);
        $this->assertSame($refund->refund_reference.'-a1', $stuck->gateway_idempotency_key);

        try {
            $this->refunds()->approveAndProcessRefund($this->accountsStaff, $stuck);
            $this->fail('A processing refund must not be sent again.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('refund', $e->errors());
        }

        $settled = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $stuck);

        $this->assertSame(OrderRefundStatus::Processed, $settled->status);
        $this->assertSame('rfnd_orphan', $settled->gateway_refund_id);
        $this->assertSame(1, $gateway->refundCalls);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_gateway_pending_refund_stays_processing_until_reconciled(): void
    {
        $order = $this->paidOrder();
        $refund = $this->refunds()->requestRefund($this->admin, $order, 20000, 'Refund', 'manual', 'pending-1');

        $pending = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund, ['simulate' => 'pending', 'gateway_refund_id' => 'sbx_ref_pending']);

        $this->assertSame(OrderRefundStatus::Processing, $pending->status);
        $this->assertSame('pending', $pending->gateway_status);
        $this->assertSame('sbx_ref_pending', $pending->gateway_refund_id);
        $this->assertSame('Processing', $pending->status->customerLabel());
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);

        $settled = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $pending);
        $this->assertSame(OrderRefundStatus::Processed, $settled->status);
        $this->assertSame(OrderPaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
    }

    public function test_invalid_state_transitions_are_rejected(): void
    {
        $this->assertFalse(OrderRefundStatus::Processed->canTransitionTo(OrderRefundStatus::Processing));
        $this->assertFalse(OrderRefundStatus::Processed->canTransitionTo(OrderRefundStatus::Failed));
        $this->assertFalse(OrderRefundStatus::Rejected->canTransitionTo(OrderRefundStatus::Processing));
        $this->assertFalse(OrderRefundStatus::Pending->canTransitionTo(OrderRefundStatus::Processed));
        $this->assertTrue(OrderRefundStatus::Processed->isTerminal());

        $order = $this->paidOrder();
        $processed = $this->refunds()->approveAndProcessRefund(
            $this->accountsStaff,
            $this->refunds()->requestRefund($this->admin, $order, 10000, 'Refund', 'manual', 'transition-a'),
        );

        $this->assertValidationError(fn () => $this->refunds()->rejectRefund($this->accountsStaff, $processed, 'Too late'), 'refund');
        $this->assertValidationError(fn () => $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $processed), 'refund');

        $pending = $this->refunds()->requestRefund($this->admin, $order->fresh(), 10000, 'Refund', 'manual', 'transition-b');
        $this->assertValidationError(fn () => $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $pending), 'refund');

        $rejected = $this->refunds()->rejectRefund($this->accountsStaff, $pending, 'Duplicate request');
        $this->assertSame(OrderRefundStatus::Rejected, $rejected->status);
        $this->assertValidationError(fn () => $this->refunds()->approveAndProcessRefund($this->accountsStaff, $rejected), 'refund');
        $this->assertSame(OrderRefundStatus::Rejected, $rejected->fresh()->status);
        $this->assertSame(OrderRefundStatus::Processed, $processed->fresh()->status);
    }

    public function test_wallet_destination_is_stored_but_not_selectable_and_never_credited(): void
    {
        $gateway = $this->fakeGateway();
        $order = $this->paidOrder();

        $this->assertFalse(RefundDestination::Wallet->isSelectable());
        $this->assertValidationError(
            fn () => $this->refunds()->requestRefund($this->admin, $order, 10000, 'Wallet please', 'manual', 'wallet-1', destination: 'wallet'),
            'destination',
        );
        $this->assertSame(0, OrderRefund::query()->count());

        $refund = $this->refunds()->requestRefund($this->admin, $order->fresh(), 10000, 'Refund', 'manual', 'wallet-2');
        $refund->forceFill(['destination' => RefundDestination::Wallet])->save();

        $this->assertValidationError(fn () => $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund->fresh()), 'destination');
        $this->assertSame(OrderRefundStatus::Pending, $refund->fresh()->status);
        $this->assertSame(0, $gateway->refundCalls);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_coupon_is_restored_exactly_once_on_full_refund_only(): void
    {
        $coupon = app(CouponAdminService::class)->create($this->admin, [
            'code' => 'REFUND50',
            'title' => 'Refund coupon',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 5000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'coupon_code' => $coupon->code,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
        app(OrderPaymentService::class)->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Upi, 'pay-coupon-'.uniqid());

        $claim = CouponRedemption::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(CouponRedemptionStatus::Redeemed, $claim->status);
        $counter = CouponCustomerDailyRedemption::query()->where('coupon_id', $coupon->id)->firstOrFail();
        $this->assertSame(1, (int) $counter->redeemed_count);

        $captured = $this->captured($order);
        $partial = $this->refunds()->requestRefund($this->admin, $order->fresh(), 10000, 'Partial', 'manual', 'coupon-partial');
        $this->refunds()->approveAndProcessRefund($this->accountsStaff, $partial);
        $this->assertSame(CouponRedemptionStatus::Redeemed, $claim->fresh()->status);

        $rest = $this->refunds()->requestRefund($this->admin, $order->fresh(), $captured - 10000, 'Rest', 'manual', 'coupon-rest');
        $pending = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $rest, ['simulate' => 'pending', 'gateway_refund_id' => 'sbx_coupon_rest']);
        $this->assertSame(CouponRedemptionStatus::Redeemed, $claim->fresh()->status);

        $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $pending);
        $restored = $claim->fresh();
        $this->assertSame(CouponRedemptionStatus::Restored, $restored->status);
        $this->assertSame(0, (int) $counter->fresh()->redeemed_count);

        $entity = ['id' => 'sbx_coupon_rest', 'amount' => $captured - 10000, 'status' => 'processed'];
        $this->refunds()->applyGatewayRefundEvent($rest->fresh(), 'refund.processed', $entity, $entity);
        $this->refunds()->approveAndProcessRefund($this->accountsStaff, $rest->fresh());
        $this->assertValidationError(fn () => $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $rest->fresh()), 'refund');

        $this->assertSame(1, CouponRedemption::query()->where('order_id', $order->id)->where('status', CouponRedemptionStatus::Restored->value)->count());
        $this->assertEquals($restored->restored_at, $claim->fresh()->restored_at);
        $this->assertSame(0, (int) $counter->fresh()->redeemed_count);
    }

    public function test_razorpay_refund_sends_idempotency_key_and_maps_5xx_to_uncertain_and_4xx_to_failed(): void
    {
        Http::fake([
            '*/payments/pay_map_1/refund' => Http::response(['error' => ['code' => 'SERVER_ERROR']], 503),
            '*/payments/pay_map_2/refund' => Http::response(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'The refund amount is invalid']], 400),
            '*/payments/pay_map_3/refund' => Http::failedConnection('timed out'),
        ]);

        [, $refund] = $this->razorpayRefund('pay_map_1', 15000, 'rzp-map-1');
        $uncertain = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $uncertain->status);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/payments/pay_map_1/refund')
            && $request->header('X-Refund-Idempotency')[0] === $refund->refund_reference.'-a1'
            && $request['notes']['refund_reference'] === $refund->refund_reference);

        [, $second] = $this->razorpayRefund('pay_map_2', 15000, 'rzp-map-2');
        $failed = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $second);
        $this->assertSame(OrderRefundStatus::Failed, $failed->status);
        $this->assertSame('BAD_REQUEST_ERROR', $failed->failure_code);
        $this->assertSame('The refund amount is invalid', $failed->failure_reason);

        [, $third] = $this->razorpayRefund('pay_map_3', 15000, 'rzp-map-3');
        $timedOut = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $third);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $timedOut->status);
    }

    public function test_razorpay_reconcile_without_refund_id_finds_the_refund_by_reference(): void
    {
        [$order, $refund] = $this->razorpayRefund('pay_lookup', 15000, 'rzp-lookup');

        Http::fake(function (Request $request) use ($refund): PromiseInterface {
            if ($request->method() === 'POST') {
                return Http::response([], 504);
            }

            return Http::response(['count' => 2, 'items' => [
                ['id' => 'rfnd_other', 'status' => 'processed', 'amount' => 999, 'notes' => ['refund_reference' => 'NB-REF-99999']],
                ['id' => 'rfnd_ours', 'status' => 'processed', 'amount' => 15000, 'notes' => ['refund_reference' => $refund->refund_reference]],
            ]]);
        });

        $uncertain = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::ReconciliationRequired, $uncertain->status);

        $reconciled = $this->refunds()->reconcileUncertainRefund($this->accountsStaff, $uncertain);

        $this->assertSame(OrderRefundStatus::Processed, $reconciled->status);
        $this->assertSame('rfnd_ours', $reconciled->gateway_refund_id);
        Http::assertSentCount(2);
        $this->assertSame(OrderPaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
    }

    public function test_refund_webhooks_settle_the_refund_and_duplicate_deliveries_do_nothing(): void
    {
        [$order, $refund] = $this->razorpayRefund('pay_hook', 15000, 'rzp-hook');

        Http::fake(['*' => Http::response(['id' => 'rfnd_hook', 'status' => 'pending', 'amount' => 15000], 200)]);
        $pending = $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::Processing, $pending->status);
        $this->assertSame('rfnd_hook', $pending->gateway_refund_id);

        $first = $this->postRefundWebhook('evt_refund_1', 'refund.processed', 'rfnd_hook', 'pay_hook', 15000, $refund->refund_reference);
        $first->assertOk()->assertJson(['status' => 'refund_processed']);
        $this->assertSame(OrderRefundStatus::Processed, $refund->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);
        $eventsAfterFirst = OrderRefundEvent::query()->where('order_refund_id', $refund->id)->count();

        $duplicate = $this->postRefundWebhook('evt_refund_1', 'refund.processed', 'rfnd_hook', 'pay_hook', 15000, $refund->refund_reference);
        $duplicate->assertOk()->assertJson(['status' => 'duplicate']);
        $this->assertSame(1, OrderPaymentEvent::query()->where('gateway_event_id', 'evt_refund_1')->count());
        $this->assertSame($eventsAfterFirst, OrderRefundEvent::query()->where('order_refund_id', $refund->id)->count());

        $late = $this->postRefundWebhook('evt_refund_2', 'refund.failed', 'rfnd_hook', 'pay_hook', 15000, $refund->refund_reference);
        $late->assertOk();
        $this->assertSame(OrderRefundStatus::Processed, $refund->fresh()->status, 'A late failure never reverses a processed refund.');
        Http::assertSentCount(1);
    }

    public function test_refund_failed_webhook_moves_a_processing_refund_to_failed(): void
    {
        [, $refund] = $this->razorpayRefund('pay_hook_fail', 15000, 'rzp-hook-fail');

        Http::fake(['*' => Http::response(['id' => 'rfnd_hook_fail', 'status' => 'pending', 'amount' => 15000], 200)]);
        $this->refunds()->approveAndProcessRefund($this->accountsStaff, $refund);

        $this->postRefundWebhook('evt_refund_fail', 'refund.failed', 'rfnd_hook_fail', 'pay_hook_fail', 15000, $refund->refund_reference)
            ->assertOk()
            ->assertJson(['status' => 'refund_failed']);

        $failed = $refund->fresh();
        $this->assertSame(OrderRefundStatus::Failed, $failed->status);
        $this->assertNull($failed->gateway_idempotency_key);
        $this->assertNull($failed->gateway_refund_id);
    }

    public function test_customer_sees_only_their_own_refund_history_without_internal_ids(): void
    {
        $order = $this->paidOrder();
        $refund = $this->refunds()->approveAndProcessRefund(
            $this->accountsStaff,
            $this->refunds()->requestRefund($this->admin, $order, 25000, 'Internal note: picker error', 'manual', 'cust-1'),
        );
        $rejected = $this->refunds()->requestRefund($this->admin, $order->fresh(), 5000, 'Rejected one', 'manual', 'cust-2');
        $this->refunds()->rejectRefund($this->accountsStaff, $rejected, 'No');

        $owner = $this->customer->user;
        $page = Livewire::actingAs($owner)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertSeeHtml('data-testid="order-detail-refunds"')
            ->assertSee('Refunded to original payment method')
            ->assertSee('₹250')
            ->assertDontSee($refund->refund_reference)
            ->assertDontSee((string) $refund->gateway_refund_id)
            ->assertDontSee((string) $refund->gateway_idempotency_key)
            ->assertDontSee('Internal note: picker error');
        $this->assertSame(1, substr_count($page->html(), 'data-testid="order-detail-refund"'), 'Rejected refunds are not listed.');

        $city = City::firstOrFail();
        $other = $this->makeCustomer($city, Area::firstOrFail(), ServiceArea::firstOrFail(), '9988776600');
        Livewire::actingAs($other->user)
            ->test(StorefrontOrders::class)
            ->call('openOrder', $order->order_code)
            ->assertForbidden();
    }

    public function test_admin_refund_permissions_and_livewire_actions_are_audited(): void
    {
        $order = $this->paidOrder();
        $refund = $this->refunds()->requestRefund($this->admin, $order, 10000, 'Refund', 'manual', 'perm-1');

        $outsider = User::factory()->create(['account_status' => AccountStatus::Active]);
        $outsider->givePermissionTo('dashboard.view');
        $this->actingAs($outsider)->get(route('admin.refunds.index'))->assertForbidden();

        $viewer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $viewer->givePermissionTo(['dashboard.view', 'refunds.view']);
        $this->actingAs($viewer)->get(route('admin.refunds.index'))->assertOk()->assertSee($refund->refund_reference);
        Livewire::actingAs($viewer)->test(AdminRefundsIndex::class)->call('approveAndProcess', $refund->id)->assertForbidden();
        $this->assertSame(OrderRefundStatus::Pending, $refund->fresh()->status);

        $this->assertFalse($this->admin->can('refunds.approve'));
        $this->assertThrows(fn () => $this->refunds()->approveAndProcessRefund($this->admin, $refund), AuthorizationException::class);

        $gateway = $this->fakeGateway();
        $gateway->refundScript = [['status' => 'failed', 'failure_reason' => 'Declined'], ['status' => 'processed', 'gateway_refund_id' => 'rfnd_ui']];

        Livewire::actingAs($this->accountsStaff)
            ->test(AdminRefundsIndex::class)
            ->call('approveAndProcess', $refund->id)
            ->assertDispatched('naati-toast', type: 'error')
            ->call('inspectRefund', $refund->id)
            ->assertSee('Declined')
            ->assertSee('Retry Refund')
            ->call('retryRefund', $refund->id)
            ->assertDispatched('naati-toast', type: 'success');

        $this->assertSame(OrderRefundStatus::Processed, $refund->fresh()->status);
        $this->assertSame(2, AdminAuditLog::query()->where('action', 'orders.refund_processed')->where('subject_id', $refund->id)->count());
        $this->assertSame($this->accountsStaff->id, AdminAuditLog::query()->where('action', 'orders.refund_processed')->latest('id')->value('actor_id'));
    }

    public function test_admin_order_screen_creates_full_and_partial_refunds_with_destination(): void
    {
        $order = $this->paidOrder();
        $captured = $this->captured($order);

        $component = Livewire::actingAs($this->admin)
            ->test(AdminOrderShow::class, ['order' => $order])
            ->assertSee('Store wallet (coming soon)')
            ->set('refundAmountRupees', '100')
            ->set('refundReason', 'Partial goodwill')
            ->call('requestRefund');

        $partial = OrderRefund::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(10000, $partial->amount_paise);
        $this->assertSame(RefundDestination::OriginalMethod, $partial->destination);

        $component->set('refundDestination', 'wallet')
            ->set('refundAmountRupees', '10')
            ->set('refundReason', 'Wallet attempt')
            ->call('requestRefund')
            ->assertHasErrors('destination');
        $this->assertSame(1, OrderRefund::query()->where('order_id', $order->id)->count());

        $component->set('refundDestination', 'original_method')
            ->call('fillFullRefund')
            ->assertSet('refundAmountRupees', number_format(($captured - 10000) / 100, 2, '.', ''))
            ->set('refundReason', 'Full remainder')
            ->call('requestRefund');

        $this->assertSame($captured, (int) OrderRefund::query()->where('order_id', $order->id)->sum('amount_paise'));
        $this->assertSame(2, OrderRefund::query()->where('order_id', $order->id)->distinct()->count('idempotency_key'));
    }

    private function refunds(): OrderRefundService
    {
        return app(OrderRefundService::class);
    }

    private function paidOrder(string $quantity = '2'): Order
    {
        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ]);

        app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'pay-'.uniqid());

        return $order->fresh();
    }

    private function captured(Order $order): int
    {
        return (int) $order->payments()->where('status', 'paid')->value('captured_amount_paise');
    }

    /**
     * @return array{0: Order, 1: OrderRefund}
     */
    private function razorpayRefund(string $gatewayPaymentId, int $amountPaise, string $key): array
    {
        config(['payment.gateway' => 'sandbox']);
        $this->app->forgetInstance(PaymentGatewayInterface::class);

        $order = $this->paidOrder();
        $order->payments()->where('status', 'paid')->update([
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'gateway_payment_id' => $gatewayPaymentId,
        ]);

        $refund = $this->refunds()->requestRefund($this->admin, $order, $amountPaise, 'Razorpay refund', 'manual', $key);

        config([
            'payment.gateway' => 'razorpay',
            'payment.razorpay.key_id' => 'rzp_test_key',
            'payment.razorpay.key_secret' => 'test_secret_value',
            'payment.razorpay.webhook_secret' => 'whsec_test_value',
            'payment.razorpay.base_url' => 'https://razorpay.test/v1',
        ]);
        $this->app->forgetInstance(PaymentGatewayInterface::class);
        Http::preventStrayRequests();

        return [$order, $refund];
    }

    private function postRefundWebhook(string $eventId, string $event, string $refundId, string $paymentId, int $amount, string $reference): TestResponse
    {
        $raw = json_encode([
            'event' => $event,
            'payload' => [
                'refund' => [
                    'entity' => [
                        'id' => $refundId,
                        'payment_id' => $paymentId,
                        'amount' => $amount,
                        'currency' => 'INR',
                        'status' => $event === 'refund.processed' ? 'processed' : 'failed',
                        'notes' => ['refund_reference' => $reference],
                    ],
                ],
                'payment' => [
                    'entity' => ['id' => $paymentId, 'order_id' => 'order_unrelated', 'amount' => $amount, 'status' => 'captured'],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $raw, 'whsec_test_value'),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
        ], $raw);
    }

    /**
     * @return object{refundScript: list<mixed>, fetchScript: list<mixed>, refundCalls: int, fetchCalls: int, keys: list<string>}
     */
    private function fakeGateway(): object
    {
        $gateway = new class extends SandboxPaymentGateway
        {
            /** @var list<mixed> */
            public array $refundScript = [];

            /** @var list<mixed> */
            public array $fetchScript = [];

            public int $refundCalls = 0;

            public int $fetchCalls = 0;

            /** @var list<string> */
            public array $keys = [];

            public function refundPayment($refund, $payment, string $idempotencyKey, array $options = []): array
            {
                $this->refundCalls++;
                $this->keys[] = $idempotencyKey;
                $next = array_shift($this->refundScript) ?? ['status' => 'processed'];

                if ($next === 'throw') {
                    throw new RuntimeException('Gateway socket timed out.');
                }

                return $next + ['gateway_refund_id' => $next['status'] === 'processed' ? 'rfnd_'.uniqid() : null, 'failure_reason' => null, 'raw_payload' => ['fake' => true]];
            }

            public function fetchRefundStatus($refund): array
            {
                $this->fetchCalls++;
                $next = array_shift($this->fetchScript) ?? ['status' => 'uncertain'];

                return $next + ['gateway_refund_id' => null, 'failure_reason' => null, 'raw_payload' => ['fake' => true]];
            }
        };

        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        return $gateway;
    }

    private function makeCustomer(City $city, Area $area, ServiceArea $serviceArea, string $mobile): CustomerProfile
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'CUST-'.uniqid()]);
        CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Asha',
            'recipient_mobile' => $mobile,
            'address_line_1' => '2nd Main',
            'pincode' => '570002',
            'is_default' => true,
        ]);

        return $profile;
    }

    private function assertValidationError(callable $callback, string $key): void
    {
        try {
            $callback();
            $this->fail("Expected a validation error for [{$key}].");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }
}
