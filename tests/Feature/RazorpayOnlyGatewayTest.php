<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Admin\Payments\Index as AdminPaymentsIndex;
use App\Livewire\Admin\Refunds\Index as AdminRefundsIndex;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use App\Services\RazorpayPaymentGateway;
use App\Services\SandboxPaymentGateway;
use Database\Seeders\RoleSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class RazorpayOnlyGatewayTest extends TestCase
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

        $city = City::create(['name' => 'Bengaluru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Indiranagar Zone',
            'pincode' => '560038',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $this->store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Indiranagar Store',
            'contact_person' => 'Manager',
            'mobile_number' => '9876543210',
            'address' => '100 Feet Road',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_orders' => true,
        ], [$serviceArea->id]);

        $customerUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customerUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::create(['user_id' => $customerUser->id, 'customer_code' => 'CUST-RZP-ONLY']);
        $this->address = CustomerAddress::create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Gokul',
            'recipient_mobile' => '9988776655',
            'address_line_1' => '23 Main',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $category = Category::create(['name' => 'Fresh', 'slug' => 'fresh', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Country Eggs',
            'slug' => 'country-eggs',
            'sku' => 'NB-EGG-1',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Piece,
            'actual_price_paise' => 65000,
            'selling_price_paise' => 60000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock($this->admin, $this->store, $this->product, 'opening_stock', '20', 'Stock');
    }

    protected function tearDown(): void
    {
        $this->useEnvironment('testing');
        parent::tearDown();
    }

    public function test_non_testing_environments_always_select_razorpay_and_forbid_sandbox(): void
    {
        $paymentConfig = require config_path('payment.php');
        $this->assertSame('razorpay', $paymentConfig['gateway']);

        $this->configureRazorpayKeys();

        foreach (['local', 'staging', 'production'] as $env) {
            $this->useEnvironment($env);
            config(['payment.gateway' => 'sandbox']);
            $this->app->forgetInstance(PaymentGatewayInterface::class);
            $this->app->forgetInstance(RazorpayPaymentGateway::class);
            $this->app->forgetInstance(SandboxPaymentGateway::class);

            $resolved = app(PaymentGatewayInterface::class);
            $this->assertInstanceOf(RazorpayPaymentGateway::class, $resolved, "Expected Razorpay in {$env}.");
            $this->assertFalse($resolved->isSandbox());
            $this->assertSame('razorpay', $resolved->gatewayName());

            $this->assertThrows(fn () => new SandboxPaymentGateway, RuntimeException::class);
            $this->assertThrows(
                fn () => app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($this->customer->user, [
                    'customer_address_id' => $this->address->id,
                    'scheduled_delivery_date' => now()->addDay()->toDateString(),
                    'delivery_slot' => 'morning',
                    'payment_method' => 'upi',
                    'idempotency_key' => 'sbx-blocked-'.$env,
                ]),
                RuntimeException::class,
            );
        }

        $this->useEnvironment('testing');
        config(['payment.gateway' => 'sandbox']);
        $this->app->forgetInstance(PaymentGatewayInterface::class);

        $testingGateway = app(PaymentGatewayInterface::class);
        $this->assertInstanceOf(SandboxPaymentGateway::class, $testingGateway);
        $this->assertTrue($testingGateway->isSandbox());
    }

    public function test_admin_views_display_real_gateway_names_and_hide_sandbox_controls_outside_testing(): void
    {
        $this->configureRazorpayKeys();

        $razorpayOrder = $this->makeOrder();
        $razorpayPayment = OrderPayment::create([
            'payment_reference' => 'NB-PAY-RZP01',
            'order_id' => $razorpayOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => $razorpayOrder->payable_amount_paise,
            'captured_amount_paise' => $razorpayOrder->payable_amount_paise,
            'gateway_order_id' => 'order_test_01',
            'gateway_payment_id' => 'pay_test_01',
            'idempotency_key' => 'cap-rzp-01',
            'payload_hash' => hash('sha256', 'cap-rzp-01'),
            'paid_at' => now(),
            'created_by' => $this->customer->user_id,
        ]);
        $razorpayOrder->update(['payment_status' => OrderPaymentStatus::Paid]);

        $refund = app(OrderRefundService::class)->requestRefund(
            $this->admin,
            $razorpayOrder->fresh(),
            10000,
            'Damaged pack',
            'manual',
            'lbl-ref-1',
        );

        $unpaidOrder = $this->makeOrder();

        $legacyOrder = $this->makeOrder();
        OrderPayment::create([
            'payment_reference' => 'NB-PAY-SBX01',
            'order_id' => $legacyOrder->id,
            'payment_method' => OrderPaymentMethod::Card,
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => $legacyOrder->payable_amount_paise,
            'captured_amount_paise' => $legacyOrder->payable_amount_paise,
            'gateway_order_id' => 'sbx_ord_legacy',
            'gateway_payment_id' => 'sbx_pay_legacy',
            'idempotency_key' => 'cap-sbx-01',
            'payload_hash' => hash('sha256', 'cap-sbx-01'),
            'paid_at' => now(),
            'created_by' => $this->admin->id,
        ]);
        $legacyOrder->update(['payment_status' => OrderPaymentStatus::Paid]);

        $this->useEnvironment('local');
        $this->app->forgetInstance(PaymentGatewayInterface::class);

        Livewire::actingAs($this->admin)
            ->test(AdminOrderShow::class, ['order' => $razorpayOrder->fresh()])
            ->assertSee('Payments (Razorpay)')
            ->assertSee('NB-PAY-RZP01 (UPI • Razorpay)')
            ->assertDontSee('Payments (Prepaid Sandbox)')
            ->assertDontSee('Process Sandbox Payment');

        Livewire::actingAs($this->admin)
            ->test(AdminOrderShow::class, ['order' => $unpaidOrder->fresh()])
            ->assertSee('Payments (Razorpay)')
            ->assertDontSee('Payments (Prepaid Sandbox)')
            ->assertDontSee('Process Sandbox Payment')
            ->call('processSandboxPayment')
            ->assertForbidden();

        Livewire::actingAs($this->admin)
            ->test(AdminOrderShow::class, ['order' => $legacyOrder->fresh()])
            ->assertSee('Payments (Sandbox)')
            ->assertSee('NB-PAY-SBX01 (Card • Sandbox)')
            ->assertDontSee('Payments (Prepaid Sandbox)');

        Livewire::actingAs($this->accountsStaff)
            ->test(AdminPaymentsIndex::class)
            ->assertSee('UPI — Razorpay')
            ->assertSee('Card — Sandbox')
            ->assertDontSee('Sandbox (Sandbox)');

        Livewire::actingAs($this->accountsStaff)
            ->test(AdminRefundsIndex::class)
            ->call('inspectRefund', $refund->id)
            ->assertSee('Razorpay')
            ->assertDontSee('(sandbox)');

        $this->assertSame('razorpay', $razorpayPayment->fresh()->gateway);
    }

    public function test_refunds_route_to_razorpay_in_non_testing_and_block_legacy_sandbox_refunds(): void
    {
        $this->configureRazorpayKeys();
        $this->useEnvironment('local');
        config(['payment.gateway' => 'sandbox']);
        $this->app->forgetInstance(PaymentGatewayInterface::class);

        $order = $this->makeOrder();
        $payable = (int) $order->payable_amount_paise;
        OrderPayment::create([
            'payment_reference' => 'NB-PAY-RZP02',
            'order_id' => $order->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'razorpay',
            'is_sandbox' => false,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => $payable,
            'captured_amount_paise' => $payable,
            'gateway_order_id' => 'order_route_02',
            'gateway_payment_id' => 'pay_route_02',
            'idempotency_key' => 'cap-rzp-02',
            'payload_hash' => hash('sha256', 'cap-rzp-02'),
            'paid_at' => now(),
            'created_by' => $this->customer->user_id,
        ]);
        $order->update(['payment_status' => OrderPaymentStatus::Paid]);

        $refundService = app(OrderRefundService::class);
        $refund = $refundService->requestRefund($this->admin, $order->fresh(), $payable, 'Full refund', 'manual', 'route-rzp-1');
        $this->assertSame('razorpay', $refund->gateway);
        $this->assertFalse($refund->is_sandbox);

        $attemptCalls = 0;
        Http::fake(function (Request $request) use (&$attemptCalls): PromiseInterface {
            $attemptCalls++;
            if ($attemptCalls === 1) {
                return Http::response([
                    'error' => [
                        'code' => 'BAD_REQUEST_ERROR',
                        'description' => 'Refunds cannot be created on your account.',
                        'reason' => 'NA',
                    ],
                ], 400);
            }

            return Http::response([
                'id' => 'rfnd_live_ok',
                'status' => 'processed',
                'amount' => $request['amount'],
            ], 200);
        });
        Http::preventStrayRequests();

        $failed = $refundService->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::Failed, $failed->status);
        $this->assertSame('Refunds cannot be created on your account.', $failed->failure_reason);
        $this->assertSame('BAD_REQUEST_ERROR', $failed->failure_code);

        $retried = $refundService->approveAndProcessRefund($this->accountsStaff, $failed);
        $this->assertSame(OrderRefundStatus::Processed, $retried->status);
        $this->assertSame('rfnd_live_ok', $retried->gateway_refund_id);
        $this->assertSame(2, $attemptCalls);
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/payments/pay_route_02/refund'));

        $legacyOrder = $this->makeOrder();
        OrderPayment::create([
            'payment_reference' => 'NB-PAY-SBX02',
            'order_id' => $legacyOrder->id,
            'payment_method' => OrderPaymentMethod::Upi,
            'gateway' => 'sandbox',
            'is_sandbox' => true,
            'status' => OrderPaymentRecordStatus::Paid,
            'expected_amount_paise' => (int) $legacyOrder->payable_amount_paise,
            'captured_amount_paise' => (int) $legacyOrder->payable_amount_paise,
            'gateway_order_id' => 'sbx_ord_02',
            'gateway_payment_id' => 'sbx_pay_02',
            'idempotency_key' => 'cap-sbx-02',
            'payload_hash' => hash('sha256', 'cap-sbx-02'),
            'paid_at' => now(),
            'created_by' => $this->admin->id,
        ]);
        $legacyOrder->update(['payment_status' => OrderPaymentStatus::Paid]);

        $legacyRefund = $refundService->requestRefund($this->admin, $legacyOrder->fresh(), 5000, 'Legacy', 'manual', 'route-sbx-1');
        $this->assertSame('sandbox', $legacyRefund->gateway);

        try {
            $refundService->approveAndProcessRefund($this->accountsStaff, $legacyRefund);
            $this->fail('Legacy sandbox refund must not process outside testing.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('refund', $e->errors());
        }

        $this->assertSame(2, $attemptCalls, 'No HTTP request was sent for a legacy sandbox refund.');
    }

    private function makeOrder(): Order
    {
        return app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ]);
    }

    private function configureRazorpayKeys(): void
    {
        config([
            'payment.razorpay.key_id' => 'rzp_test_key',
            'payment.razorpay.key_secret' => 'test_secret_value',
            'payment.razorpay.webhook_secret' => 'whsec_test_value',
            'payment.razorpay.base_url' => 'https://razorpay.test/v1',
        ]);
    }

    private function useEnvironment(string $environment): void
    {
        $this->app->detectEnvironment(fn (): string => $environment);
        $this->app['env'] = $environment;
    }
}
