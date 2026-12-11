<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase10PromotionsPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_open_promotion_screens_and_order_manager_is_scoped(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $this->actingAs($admin)->get(route('admin.coupons.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.deals.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.last-minute-additions.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.delivery-instructions.index'))->assertOk();

        $orderManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $orderManager->assignRole(AdminRole::OrderManager->value);

        $this->actingAs($orderManager)->get(route('admin.coupons.index'))->assertOk();
        $this->actingAs($orderManager)->get(route('admin.deals.index'))->assertForbidden();
        $this->actingAs($orderManager)->get(route('admin.last-minute-additions.index'))->assertForbidden();
    }
}
