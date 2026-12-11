<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\ServiceArea;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Phase8OrdersIndexStatusCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_index_renders_status_count_cards_including_zero_counts(): void
    {
        $this->seed(RoleSeeder::class);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'CountCity', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'CountArea', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'CountZone',
            'pincode' => '560101',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $customerUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customerUser->assignRole(CustomerRole::Customer->value);
        $customer = CustomerProfile::create([
            'user_id' => $customerUser->id,
            'customer_code' => 'CUST-COUNT-1',
        ]);
        $address = CustomerAddress::create([
            'customer_profile_id' => $customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Count Customer',
            'recipient_mobile' => '9900110011',
            'address_line_1' => '1 Count Street',
            'pincode' => '560101',
            'is_default' => true,
        ]);

        $snapshot = [
            'label' => 'Home',
            'recipient_name' => 'Count Customer',
            'recipient_mobile' => '9900110011',
            'address_line_1' => '1 Count Street',
            'city' => $city->name,
            'pincode' => '560101',
        ];

        // Baseline protects against leftover rows if a prior test left unrolled MySQL state.
        /** @var array<string, int> $baselineGrouped */
        $baselineGrouped = Order::query()
            ->selectRaw('order_status, COUNT(*) as aggregate')
            ->groupBy('order_status')
            ->pluck('aggregate', 'order_status')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $seededStatuses = [
            OrderStatus::PendingPayment->value => 2,
            OrderStatus::Placed->value => 1,
            OrderStatus::Confirmed->value => 3,
            OrderStatus::Cancelled->value => 1,
        ];

        $sequence = 1;
        foreach ($seededStatuses as $status => $count) {
            for ($i = 0; $i < $count; $i++) {
                Order::query()->create([
                    'order_code' => 'NB-ORD-COUNT-'.str_pad((string) $sequence++, 4, '0', STR_PAD_LEFT),
                    'customer_profile_id' => $customer->id,
                    'customer_address_id' => $address->id,
                    'service_area_id' => $serviceArea->id,
                    'delivery_address_snapshot' => $snapshot,
                    'order_status' => $status,
                    'payment_status' => OrderPaymentStatus::Unpaid->value,
                    'reservation_status' => OrderReservationStatus::Unreserved->value,
                    'delivery_status' => OrderDeliveryStatus::Unassigned->value,
                    'subtotal_paise' => 100000,
                    'discount_paise' => 0,
                    'delivery_charge_paise' => 0,
                    'payable_amount_paise' => 100000,
                    'currency' => 'INR',
                    'source_channel' => 'admin',
                    'created_by' => $admin->id,
                ]);
            }
        }

        $expectedCounts = [];
        $expectedTotal = 0;
        foreach (OrderStatus::cases() as $status) {
            $count = ($baselineGrouped[$status->value] ?? 0) + ($seededStatuses[$status->value] ?? 0);
            $expectedCounts[$status->value] = $count;
            $expectedTotal += $count;
        }

        $zeroStatus = collect(OrderStatus::cases())
            ->first(fn (OrderStatus $status): bool => $expectedCounts[$status->value] === 0);
        $this->assertNotNull($zeroStatus, 'Expected at least one OrderStatus with a zero count card.');

        $component = Livewire::actingAs($admin)
            ->test(OrdersIndex::class)
            ->assertSee('Total orders')
            ->assertViewHas('totalOrders', $expectedTotal)
            ->assertViewHas('orderStatusCounts', $expectedCounts)
            ->assertSet('orderStatus', '');

        foreach (OrderStatus::cases() as $status) {
            $component->assertSee($status->label());
        }

        $component
            ->call('filterByOrderStatus', OrderStatus::Confirmed->value)
            ->assertSet('orderStatus', OrderStatus::Confirmed->value)
            ->call('filterByOrderStatus', OrderStatus::Confirmed->value)
            ->assertSet('orderStatus', '')
            ->set('search', 'does-not-match-any-order')
            ->assertViewHas('totalOrders', $expectedTotal)
            ->assertViewHas('orderStatusCounts', $expectedCounts)
            ->assertSeeHtml('>'.$expectedCounts[OrderStatus::Confirmed->value].'<');
    }
}
