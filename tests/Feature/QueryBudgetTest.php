<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Dashboard;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\ReportingMetrics;
use App\Services\SettingValueStore;
use App\Support\ReportPeriod;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Query-count ceilings for the pages that were slow, so an N+1 or a per-bucket / per-setting query cannot creep back in.
 * Ceilings sit a little above the measured counts; they are about shape, not exact numbers.
 */
class QueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private CustomerProfile $profile;

    /** @var list<array{0: Product, 1: ProductPackage}> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::SuperAdmin->value);

        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Budget Area', 'is_active' => true]);
        $store = LocalStore::query()->create([
            'name' => 'Budget Hub', 'store_code' => 'BDG01', 'contact_person' => 'L', 'mobile_number' => '9876500112',
            'email' => 'budget@naati.test', 'address' => 'T', 'city_id' => $city->id, 'area_id' => $area->id, 'is_active' => true,
        ]);
        $serviceArea = ServiceArea::query()->create(['area_id' => $area->id, 'pincode' => '560112', 'delivery_charge_paise' => 3500, 'is_active' => true])->fresh(['area.city']);

        $category = Category::query()->create(['slug' => 'budget-cat', 'name' => 'Budget Cat', 'is_active' => true]);
        foreach (range(1, 6) as $n) {
            $product = Product::query()->create([
                'category_id' => $category->id, 'name' => "Budget $n", 'slug' => "budget-$n", 'sku' => "BG-$n",
                'unit_quantity' => 1, 'unit_of_measure' => UnitOfMeasure::Kilogram,
                'actual_price_paise' => 130000, 'selling_price_paise' => 120000, 'is_active' => true, 'short_description' => 'x',
            ]);
            $package = ProductPackage::query()->create([
                'product_id' => $product->id, 'quantity' => 1, 'unit_of_measure' => UnitOfMeasure::Kilogram,
                'selling_price_paise' => 120000, 'actual_price_paise' => 130000, 'is_default' => true, 'display_order' => 1,
            ]);
            StoreInventory::query()->create(['local_store_id' => $store->id, 'product_id' => $product->id, 'quantity_on_hand' => '500.000', 'reserved_quantity' => '0.000', 'is_active' => true]);
            $this->products[] = [$product, $package];
        }

        $this->customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->customer->assignRole(CustomerRole::Customer->value);
        $this->profile = CustomerProfile::query()->create(['user_id' => $this->customer->id, 'customer_code' => 'BDG-1']);
        $this->customer->setRelation('customerProfile', $this->profile);
        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $this->profile->id, 'address_type' => AddressType::Home, 'recipient_name' => 'Budget',
            'recipient_mobile' => '+919876540012', 'address_line_1' => '1 Budget Lane', 'city_id' => $city->id, 'area_id' => $area->id,
            'service_area_id' => $serviceArea->id, 'city' => $city->name, 'area' => $area->name, 'pincode' => $serviceArea->pincode,
            'is_default' => true, 'is_active' => true,
        ]);

        $cart = app(CartService::class);
        foreach (range(0, 2) as $n) {
            $cart->add($this->customer, $this->products[$n][0]->id, $this->products[$n][1]->id, 1);
            app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($this->customer, [
                'customer_address_id' => $address->id, 'scheduled_delivery_date' => '2026-12-16', 'delivery_slot' => DeliverySlot::Morning->value,
                'payment_method' => OrderPaymentMethod::Upi->value, 'idempotency_key' => 'budget-'.$n, 'use_wallet' => false,
            ]);
        }
        foreach (range(3, 5) as $n) {
            $cart->add($this->customer, $this->products[$n][0]->id, $this->products[$n][1]->id, 2);
        }
    }

    public function test_storefront_cart_prices_the_basket_once(): void
    {
        $this->actingAs($this->customer);

        $queries = $this->countQueries(fn () => $this->get('/cart')->assertOk());

        $this->assertLessThanOrEqual(48, $queries, "Storefront cart ran {$queries} queries.");
    }

    public function test_storefront_home_stays_within_its_query_budget(): void
    {
        $this->actingAs($this->customer);

        $queries = $this->countQueries(fn () => $this->get('/')->assertOk());

        $this->assertLessThanOrEqual(48, $queries, "Storefront home ran {$queries} queries.");
    }

    public function test_cart_quantity_map_from_lines_matches_the_database_map(): void
    {
        $cart = app(CartService::class);
        $lines = $cart->summarizeForUser($this->customer)['lines'];

        $this->assertNotEmpty($lines);
        $this->assertSame($cart->quantityMapForUser($this->customer), $cart->quantityMapFromLines($lines));
    }

    public function test_admin_dashboard_query_count_does_not_grow_with_chart_buckets(): void
    {
        $this->actingAs($this->admin);

        $hourly = $this->countQueries(fn () => $this->get(route('admin.dashboard'))->assertOk());

        $this->assertLessThanOrEqual(42, $hourly, "Admin dashboard (24 hourly buckets) ran {$hourly} queries.");

        $weekly = $this->countQueries(function (): void {
            Livewire::actingAs($this->admin)
                ->test(Dashboard::class)
                ->call('setChartView', 'weekly')
                ->assertOk();
        });

        $this->assertLessThanOrEqual(60, $weekly, "Admin dashboard (weekly) ran {$weekly} queries.");
    }

    public function test_bucketed_revenue_matches_the_per_bucket_totals(): void
    {
        $now = Carbon::now('Asia/Kolkata');
        $payments = OrderPayment::query()->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(3, $payments->count());

        foreach ($payments as $index => $payment) {
            $payment->forceFill([
                'is_sandbox' => false,
                'status' => 'paid',
                'paid_at' => $now->copy()->startOfDay()->addHours(3 + ($index * 5))->addMinutes(15),
                'captured_amount_paise' => 100000 + ($index * 2500),
            ])->save();
        }

        $buckets = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $start = $now->copy()->startOfDay()->setTime($hour, 0, 0);
            $buckets[] = [$start, $start->copy()->addHour()];
        }

        $reporting = app(ReportingMetrics::class);
        $expected = array_map(
            fn (array $bucket): int => $reporting->netRevenuePaise(new ReportPeriod('bucket', $bucket[0], $bucket[1], 'b')),
            $buckets,
        );

        $this->assertGreaterThan(0, array_sum($expected));
        $this->assertSame($expected, $reporting->netRevenueByBucket($buckets));
        $this->assertSame([], $reporting->netRevenueByBucket([]));
    }

    public function test_admin_customer_wallet_tab_stays_within_its_query_budget(): void
    {
        $this->actingAs($this->admin);

        $queries = $this->countQueries(fn () => $this->get(route('admin.customers.show', $this->profile).'?tab=wallet')->assertOk());

        $this->assertLessThanOrEqual(66, $queries, "Admin customer wallet tab ran {$queries} queries.");
    }

    public function test_setting_values_are_read_once_per_request_and_refreshed_on_save(): void
    {
        SystemSetting::query()->updateOrCreate(['key' => 'budget.probe'], ['value' => 'one']);
        $store = app(SettingValueStore::class);

        $reads = $this->countQueries(function () use ($store): void {
            $this->assertSame('one', $store->get('budget.probe'));
            $this->assertSame('one', $store->get('budget.probe'));
            $this->assertSame('one', $store->get('budget.probe'));
        });
        $this->assertSame(1, $reads);

        SystemSetting::query()->where('key', 'budget.probe')->first()->update(['value' => 'two']);
        $this->assertSame('two', $store->get('budget.probe'));

        $this->assertNull($store->get('budget.missing'));
        SystemSetting::query()->create(['key' => 'budget.missing', 'value' => 'now-here']);
        $this->assertSame('now-here', $store->get('budget.missing'));
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private function countQueries(callable $callback): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $callback();

        return $count;
    }
}
