<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\DeliveryPartner;
use App\Services\DeliveryPartnerAssignmentService;
use App\Services\OrderDeliveryService;
use App\Services\SubscriptionPackOrderService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class PartnerAutoAssignPa1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_three_partners_six_orders_distribute_two_two_two_and_ignore_terminal(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('PA1A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876501001', 'Dist Customer');
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $p1 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider One');
        $p2 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider Two');
        $p3 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Rider Three');

        // Give p1 two TERMINAL orders -> MUST NOT count against p1
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-TERM1',
            'assigned_delivery_partner_id' => $p1->id,
            'order_status' => OrderStatus::Completed,
            'delivery_status' => OrderDeliveryStatus::Delivered,
            'scheduled_delivery_date' => $tomorrow,
        ]);
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-TERM2',
            'assigned_delivery_partner_id' => $p1->id,
            'order_status' => OrderStatus::Cancelled,
            'delivery_status' => OrderDeliveryStatus::Cancelled,
            'scheduled_delivery_date' => $tomorrow,
        ]);

        // Inactive partner in same store must NEVER be picked
        $inactive = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Inactive Rider');
        $inactive->update(['is_active' => false]);

        $packService = app(SubscriptionPackOrderService::class);
        $counts = [$p1->id => 0, $p2->id => 0, $p3->id => 0];

        for ($i = 1; $i <= 6; $i++) {
            $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
                'order_code' => 'NB-PA1-ORD'.$i,
                'order_status' => OrderStatus::Confirmed,
                'delivery_status' => OrderDeliveryStatus::StoreAssigned,
                'scheduled_delivery_date' => $tomorrow,
            ]);
            $assigned = $packService->autoAssignPartner($order, $geo['store'], $geo['serviceArea'], $admin);
            $this->assertNotNull($assigned);
            $this->assertNotSame($inactive->id, $assigned->id);
            $counts[$assigned->id]++;
        }

        $this->assertSame(2, $counts[$p1->id]);
        $this->assertSame(2, $counts[$p2->id]);
        $this->assertSame(2, $counts[$p3->id]);
    }

    public function test_busy_partner_gets_fewer_already_assigned_unchanged_and_only_chosen_notified(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);

        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('PA1B');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876501002', 'Busy Customer');
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $p1 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Busy Rider');
        $p2 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Free Rider');

        // p1 already has 2 open orders for tomorrow
        foreach ([1, 2] as $n) {
            $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
                'order_code' => 'NB-PA1-OPEN'.$n,
                'assigned_delivery_partner_id' => $p1->id,
                'order_status' => OrderStatus::Confirmed,
                'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
                'scheduled_delivery_date' => $tomorrow,
            ]);
        }

        $newOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-NEW',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'scheduled_delivery_date' => $tomorrow,
        ]);

        $assigned = app(SubscriptionPackOrderService::class)->autoAssignPartner($newOrder, $geo['store'], $geo['serviceArea'], $admin);
        $this->assertSame($p2->id, $assigned?->id);

        // Only chosen partner (p2) is notified once
        Event::assertDispatched(
            AdminOperationalAlertOccurred::class,
            fn ($e): bool => $e->type === AdminNotificationType::DeliveryAssigned
                && $e->recipientUserIds === [$p2->user_id],
        );

        // Calling autoAssignPartner again on already-assigned order is a no-op (idempotent)
        $second = app(SubscriptionPackOrderService::class)->autoAssignPartner($newOrder->fresh(), $geo['store'], $geo['serviceArea'], $admin);
        $this->assertNull($second);
        $this->assertSame($p2->id, $newOrder->fresh()->assigned_delivery_partner_id);
    }

    public function test_normal_order_auto_assign_uses_shared_service_and_respects_manual_mode(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('PA1N');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876501003', 'Normal Customer');
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $p1 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Normal Rider 1');
        $p2 = $this->makeDeliveryPartnerForStore($geo['store'], $geo['serviceArea'], 'Normal Rider 2');

        // Give p1 an open order so balanced picker MUST pick p2
        $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-NOPEN',
            'is_subscription' => false,
            'assigned_delivery_partner_id' => $p1->id,
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'scheduled_delivery_date' => $tomorrow,
        ]);

        $geo['store']->update(['partner_assignment_mode' => StorePartnerAssignmentMode::Automatic]);
        $normalOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-NORM1',
            'is_subscription' => false,
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'scheduled_delivery_date' => $tomorrow,
        ]);

        $updated = app(OrderDeliveryService::class)->assignPartner($admin, $normalOrder, null, 'Auto assign test');
        $this->assertSame($p2->id, $updated->assigned_delivery_partner_id);

        // Manual mode store refuses auto-assign
        $geo['store']->update(['partner_assignment_mode' => StorePartnerAssignmentMode::Manual]);
        $manualOrder = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-MAN1',
            'is_subscription' => false,
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'scheduled_delivery_date' => $tomorrow,
        ]);

        $this->expectException(ValidationException::class);
        app(OrderDeliveryService::class)->assignPartner($admin, $manualOrder->fresh('assignedStore'), null, 'Should block');
    }

    public function test_no_partner_leaves_order_unassigned(): void
    {
        $admin = $this->makeSubAdmin(AdminRole::SuperAdmin->value);
        $geo = $this->makeGeoAndStore('PA1Z');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876501004', 'Zero Customer');

        $order = $this->makeSubscriptionOrder($cust['profile'], $cust['address'], $geo['serviceArea'], $geo['store'], [
            'order_code' => 'NB-PA1-ZERO',
            'order_status' => OrderStatus::Confirmed,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
        ]);

        $picked = app(DeliveryPartnerAssignmentService::class)->pickFor($order, $geo['store'], $geo['serviceArea'], false);
        $this->assertNull($picked);

        $assigned = app(SubscriptionPackOrderService::class)->autoAssignPartner($order, $geo['store'], $geo['serviceArea'], $admin);
        $this->assertNull($assigned);
        $this->assertNull($order->fresh()->assigned_delivery_partner_id);
    }
}
