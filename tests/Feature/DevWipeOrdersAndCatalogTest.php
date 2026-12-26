<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CouponDiscountType;
use App\Enums\CustomerRole;
use App\Enums\InventoryMovementType;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Enums\WalletTransactionType;
use App\Models\Agronomist;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\InventoryMovement;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ProductVerification;
use App\Models\Recipe;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Wishlist;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DevWipeOrdersAndCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_command_refuses_in_production_and_without_force(): void
    {
        $this->artisan('dev:wipe-orders-and-catalog')
            ->assertExitCode(1);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->artisan('dev:wipe-orders-and-catalog --force')
                ->assertExitCode(1);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_command_wipes_orders_inventory_and_catalog_while_preserving_core_records_and_wallet_consistency(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $customerUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customerUser->assignRole(CustomerRole::Customer->value);
        $customer = CustomerProfile::create(['user_id' => $customerUser->id, 'customer_code' => 'CUST-WIPE-1']);

        $city = City::create(['name' => 'WipeCity', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'WipeArea', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'area_id' => $area->id,
            'pincode' => '560038',
            'delivery_charge_paise' => 2500,
            'daily_capacity' => 50,
            'is_active' => true,
        ]);

        $address = CustomerAddress::create([
            'customer_profile_id' => $customer->id,
            'address_label' => 'Home',
            'recipient_name' => 'Test User',
            'recipient_mobile' => '+919111111111',
            'address_line_1' => '12 Main Road',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'city' => 'WipeCity',
            'area' => 'WipeArea',
            'pincode' => '560038',
            'service_area_id' => $serviceArea->id,
            'is_default' => true,
            'is_active' => true,
        ]);

        $store = LocalStore::create([
            'store_code' => 'STR-WIPE-1',
            'name' => 'Wipe Store',
            'contact_person' => 'Mgr',
            'mobile_number' => '+919222222222',
            'email' => 'wipe@store.test',
            'address' => 'Main Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_enabled' => false,
            'partner_assignment_mode' => StorePartnerAssignmentMode::Manual,
        ]);

        SystemSetting::query()->updateOrCreate(
            ['key' => 'wipe_keep_setting'],
            ['value' => 'preserved', 'updated_by' => $admin->id],
        );

        $agronomist = Agronomist::create([
            'agronomist_code' => 'AGR-WIPE-1',
            'name' => 'Dr. Keep',
            'qualification' => 'Ph.D. Agronomy',
            'is_active' => true,
        ]);

        $category = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Wipe Veg',
            'slug' => 'wipe-veg',
            'display_order' => 1,
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'WIPE-001',
            'name' => 'Wipe Tomato',
            'slug' => 'wipe-tomato',
            'short_description' => 'Short',
            'description' => 'Full',
            'shelf_life' => '3 days',
            'unit_quantity' => '0.500',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 2500,
            'actual_price_paise' => 3000,
            'is_active' => true,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => '0.500',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 2500,
            'actual_price_paise' => 3000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        $recipe = Recipe::create([
            'recipe_code' => 'RCP-WIPE-1',
            'title' => 'Wipe Curry',
            'slug' => 'wipe-curry',
            'short_description' => 'Quick',
            'ingredients' => 'Tomato',
            'preparation_steps' => 'Cook',
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 10,
            'servings' => 2,
            'difficulty' => 'easy',
            'status' => 'published',
        ]);

        DB::table('product_recipe')->insert([
            'product_id' => $product->id,
            'recipe_id' => $recipe->id,
            'display_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ProductVerification::create([
            'product_id' => $product->id,
            'agronomist_id' => $agronomist->id,
            'status' => 'approved_by_admin',
            'is_current' => true,
        ]);

        Wishlist::create([
            'user_id' => $customerUser->id,
            'product_id' => $product->id,
        ]);

        $inventory = StoreInventory::create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '25.000',
            'reserved_quantity' => '0.000',
            'low_stock_threshold' => '2.000',
            'is_active' => true,
        ]);

        InventoryMovement::create([
            'store_inventory_id' => $inventory->id,
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => InventoryMovementType::StockIn,
            'quantity_delta' => '25.000',
            'balance_before' => '0.000',
            'balance_after' => '25.000',
            'reason' => 'Initial stock',
            'created_by' => $admin->id,
        ]);

        $coupon = Coupon::create([
            'code' => 'KEEP50',
            'title' => 'Keep Coupon',
            'application_mode' => 'manual',
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 5000,
            'eligibility_scope' => 'combined',
            'is_active' => true,
        ]);

        DB::table('coupon_product_eligibilities')->insert([
            'coupon_id' => $coupon->id,
            'product_id' => $product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('coupon_category_eligibilities')->insert([
            'coupon_id' => $coupon->id,
            'category_id' => $category->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $order = Order::create([
            'order_code' => 'NB-ORD-00001',
            'customer_profile_id' => $customer->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $serviceArea->id,
            'assigned_store_id' => $store->id,
            'order_status' => OrderStatus::Placed,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'reservation_status' => OrderReservationStatus::Unreserved,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'subtotal_paise' => 2500,
            'discount_paise' => 0,
            'delivery_charge_paise' => 2500,
            'payable_amount_paise' => 5000,
            'source_channel' => 'admin',
            'delivery_address_snapshot' => ['line1' => '12 Main Road'],
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'product_name_snapshot' => $product->name,
            'sku_code_snapshot' => $product->sku,
            'unit_quantity_snapshot' => '0.500',
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'quantity' => '0.500',
            'unit_price_paise' => 2500,
            'line_subtotal_paise' => 2500,
            'net_line_paise' => 2500,
        ]);

        $wallet = Wallet::create([
            'user_id' => $customerUser->id,
            'balance_paise' => 15000,
        ]);

        // Non-order credit (should remain)
        WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::Credit,
            'amount_paise' => 10000,
            'balance_after_paise' => 10000,
            'source' => WalletTransactionSource::AdminAdjustment,
            'idempotency_key' => 'wipe-keep-1',
            'note' => 'Keep me',
            'created_by' => $admin->id,
        ]);

        // Order-linked cashback credit (should be deleted)
        WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::Credit,
            'amount_paise' => 5000,
            'balance_after_paise' => 15000,
            'source' => WalletTransactionSource::Cashback,
            'order_id' => $order->id,
            'idempotency_key' => 'wipe-del-1',
            'note' => 'Order cashback',
            'created_by' => $admin->id,
        ]);

        DB::table('sequence_counters')->where('sequence_key', 'order_code')->update(['current_value' => 42]);

        $this->artisan('dev:wipe-orders-and-catalog --force')
            ->expectsQuestion('Type WIPE to confirm deleting all orders, inventory history, and catalogue data', 'WIPE')
            ->assertExitCode(0);

        // Orders, inventory & catalogue are gone
        $this->assertSame(0, Order::count());
        $this->assertSame(0, OrderItem::count());
        $this->assertSame(0, StoreInventory::count());
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductPackage::count());
        $this->assertSame(0, ProductVerification::count());
        $this->assertSame(0, Category::count());
        $this->assertSame(0, Recipe::count());
        $this->assertSame(0, Wishlist::count());
        $this->assertSame(0, DB::table('coupon_product_eligibilities')->count());
        $this->assertSame(0, DB::table('coupon_category_eligibilities')->count());
        $this->assertSame(0, WalletTransaction::whereNotNull('order_id')->count());

        // Core records remain intact
        $this->assertSame(1, CustomerProfile::whereKey($customer->id)->count());
        $this->assertSame(1, User::whereKey($admin->id)->count());
        $this->assertSame(1, SystemSetting::where('key', 'wipe_keep_setting')->count());
        $this->assertSame(1, Coupon::whereKey($coupon->id)->count());
        $this->assertSame(1, Agronomist::whereKey($agronomist->id)->count());
        $this->assertSame(1, LocalStore::whereKey($store->id)->count());

        // Wallet balance recomputed from remaining non-order ledger entry
        $this->assertSame(1, WalletTransaction::where('wallet_id', $wallet->id)->count());
        $this->assertSame(10000, (int) $wallet->fresh()->balance_paise);

        // Order sequence counter reset
        $this->assertSame(0, (int) DB::table('sequence_counters')->where('sequence_key', 'order_code')->value('current_value'));
    }
}
