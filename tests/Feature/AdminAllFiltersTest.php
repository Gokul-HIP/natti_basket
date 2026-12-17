<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\CustomerType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderRefundStatus;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Deliveries\Index as DeliveriesIndex;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Payments\Index as PaymentsIndex;
use App\Livewire\Admin\Refunds\Index as RefundsIndex;
use App\Livewire\Admin\ServiceAreas\Index as ServiceAreasIndex;
use App\Livewire\Admin\Staff\Index as StaffIndex;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAllFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => AdminRole::SuperAdmin->value, 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole($role);
    }

    public function test_orders_filters_and_search_filter_results_and_reset(): void
    {
        $custRole = Role::firstOrCreate(['name' => 'Customer', 'guard_name' => 'web']);
        $custUser = User::factory()->create(['name' => 'Filter Cust']);
        $custUser->assignRole($custRole);

        $profile = CustomerProfile::create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-FLT-001',
            'full_name' => 'Filter Cust',
            'mobile_number' => '9876500999',
            'email' => $custUser->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);

        $city = City::create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $sa = ServiceArea::create(['city_id' => $city->id, 'area_id' => $area->id, 'name' => 'Indiranagar Main', 'pincode' => '560038', 'is_active' => true, 'delivery_charge_paise' => 4000]);
        $addr = CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => 'Filter Cust',
            'recipient_mobile' => '9876500999',
            'address_line_1' => '100 Ft Rd',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $pendingOrder = Order::create([
            'order_code' => 'NBFLT001',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => 'Filter Cust', 'address_line_1' => '100 Ft Rd', 'city' => 'Bengaluru', 'pincode' => '560038'],
            'order_status' => 'pending_payment',
            'payment_status' => 'unpaid',
            'delivery_status' => 'store_assigned',
            'reservation_status' => 'unreserved',
            'subtotal_paise' => 100000,
            'discount_paise' => 0,
            'delivery_charge_paise' => 4000,
            'payable_amount_paise' => 104000,
            'placed_at' => now(),
        ]);

        $completedOrder = Order::create([
            'order_code' => 'NBFLT002',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $addr->id,
            'service_area_id' => $sa->id,
            'delivery_address_snapshot' => ['recipient_name' => 'Filter Cust', 'address_line_1' => '100 Ft Rd', 'city' => 'Bengaluru', 'pincode' => '560038'],
            'order_status' => 'completed',
            'payment_status' => 'paid',
            'delivery_status' => 'delivered',
            'reservation_status' => 'consumed',
            'subtotal_paise' => 100000,
            'discount_paise' => 0,
            'delivery_charge_paise' => 4000,
            'payable_amount_paise' => 104000,
            'placed_at' => now(),
        ]);

        $this->actingAs($this->admin);

        Livewire::test(OrdersIndex::class)
            ->assertSee($pendingOrder->order_code)
            ->assertSee($completedOrder->order_code)
            ->set('orderStatus', 'pending_payment')
            ->assertSee($pendingOrder->order_code)
            ->assertDontSee($completedOrder->order_code)
            ->set('paymentStatus', 'unpaid')
            ->set('deliveryStatus', 'store_assigned')
            ->assertSee($pendingOrder->order_code)
            ->assertDontSee($completedOrder->order_code)
            ->set('orderStatus', '')
            ->set('paymentStatus', '')
            ->set('deliveryStatus', '')
            ->assertSee($pendingOrder->order_code)
            ->assertSee($completedOrder->order_code)
            ->set('search', 'NBFLT002')
            ->assertSee($completedOrder->order_code)
            ->assertDontSee($pendingOrder->order_code);

        Livewire::test(DeliveriesIndex::class)
            ->set('deliveryStatus', 'store_assigned')
            ->assertSee($pendingOrder->order_code)
            ->assertDontSee($completedOrder->order_code);

        OrderPayment::create([
            'order_id' => $pendingOrder->id,
            'payment_reference' => 'PAY-FLT-01',
            'idempotency_key' => 'idem-flt-01',
            'payload_hash' => hash('sha256', 'idem-flt-01'),
            'payment_method' => OrderPaymentMethod::cases()[0],
            'gateway' => 'sandbox',
            'expected_amount_paise' => 104000,
            'paid_amount_paise' => 0,
            'status' => 'initiated',
        ]);
        $paidPayment = OrderPayment::create([
            'order_id' => $completedOrder->id,
            'payment_reference' => 'PAY-FLT-02',
            'idempotency_key' => 'idem-flt-02',
            'payload_hash' => hash('sha256', 'idem-flt-02'),
            'payment_method' => OrderPaymentMethod::cases()[0],
            'gateway' => 'sandbox',
            'expected_amount_paise' => 104000,
            'paid_amount_paise' => 104000,
            'status' => 'paid',
        ]);

        Livewire::test(PaymentsIndex::class)
            ->set('status', 'initiated')
            ->assertSee('PAY-FLT-01')
            ->assertDontSee('PAY-FLT-02');

        $refundStatusA = OrderRefundStatus::cases()[0]->value;
        $refundStatusB = OrderRefundStatus::cases()[1]->value;

        OrderRefund::create([
            'order_id' => $completedOrder->id,
            'order_payment_id' => $paidPayment->id,
            'refund_reference' => 'REF-FLT-01',
            'idempotency_key' => 'ref-idem-01',
            'payload_hash' => hash('sha256', 'ref-idem-01'),
            'amount_paise' => 50000,
            'reason' => 'Test refund',
            'status' => $refundStatusA,
        ]);
        OrderRefund::create([
            'order_id' => $completedOrder->id,
            'order_payment_id' => $paidPayment->id,
            'refund_reference' => 'REF-FLT-02',
            'idempotency_key' => 'ref-idem-02',
            'payload_hash' => hash('sha256', 'ref-idem-02'),
            'amount_paise' => 50000,
            'reason' => 'Test refund 2',
            'status' => $refundStatusB,
        ]);

        Livewire::test(RefundsIndex::class)
            ->set('status', $refundStatusA)
            ->assertSee('REF-FLT-01')
            ->assertDontSee('REF-FLT-02');
    }

    public function test_customers_staff_and_service_areas_filters_work(): void
    {
        $this->actingAs($this->admin);

        $c1 = User::factory()->create(['name' => 'Active Alice']);
        $c2 = User::factory()->create(['name' => 'Inactive Bob', 'account_status' => 'inactive']);
        CustomerProfile::create([
            'user_id' => $c1->id,
            'customer_code' => 'CUST-A1',
            'full_name' => 'Active Alice',
            'mobile_number' => '9000000001',
            'email' => $c1->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);
        CustomerProfile::create([
            'user_id' => $c2->id,
            'customer_code' => 'CUST-B2',
            'full_name' => 'Inactive Bob',
            'mobile_number' => '9000000002',
            'email' => $c2->email,
            'account_status' => 'inactive',
            'customer_type' => CustomerType::cases()[0],
        ]);

        Livewire::test(CustomersIndex::class)
            ->set('statusFilter', 'active')
            ->assertSee('CUST-A1')
            ->assertDontSee('CUST-B2');

        $staffRole = Role::firstOrCreate(['name' => AdminRole::OrderManager->value, 'guard_name' => 'web']);
        $inactiveStaff = User::factory()->create(['name' => 'Inactive Staffer', 'account_status' => 'inactive']);
        $inactiveStaff->assignRole($staffRole);
        Livewire::test(StaffIndex::class)
            ->set('statusFilter', 'inactive')
            ->assertSee('Inactive Staffer')
            ->assertDontSee($this->admin->name);

        $city = City::create(['name' => 'Mysuru', 'state' => 'Karnataka', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Gokulam', 'is_active' => true]);
        ServiceArea::create(['city_id' => $city->id, 'area_id' => $area->id, 'name' => 'Gokulam 1', 'pincode' => '570002', 'is_active' => true, 'delivery_charge_paise' => 3000]);
        ServiceArea::create(['city_id' => $city->id, 'area_id' => $area->id, 'name' => 'Gokulam 2', 'pincode' => '570003', 'is_active' => false, 'delivery_charge_paise' => 3000]);

        Livewire::test(ServiceAreasIndex::class)
            ->set('statusFilter', 'inactive')
            ->assertSee('570003')
            ->assertDontSee('570002');
    }
}
