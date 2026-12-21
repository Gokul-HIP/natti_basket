<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\DeliveryPartnerService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Tests\Concerns\RemovesCommittedTestRows;
use Tests\TestCase;

class Phase8ConcurrencyTest extends TestCase
{
    use RemovesCommittedTestRows;

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapshotCommittedRows();
    }

    protected function tearDown(): void
    {
        try {
            $this->removeRowsCommittedSinceSnapshot();
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_payment_idempotency_and_cancel_vs_dispatch_race(): void
    {
        $this->seed(RoleSeeder::class);

        $testDb = (string) config('database.connections.mysql.database');
        $this->assertSame('naatibasket_test', $testDb);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $suffix = uniqid();
        $city = City::create(['name' => 'ConcCity_'.$suffix, 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'ConcArea_'.$suffix, 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'ConcZone_'.$suffix,
            'pincode' => '560099',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $store = app(LocalStoreService::class)->create($admin, [
            'name' => 'Conc Store '.$suffix,
            'contact_person' => 'Conc Manager',
            'mobile_number' => '9876543205',
            'address' => '50 Conc Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_orders' => true,
        ], [$serviceArea->id]);

        $partner = app(DeliveryPartnerService::class)->create($admin, [
            'name' => 'Conc Partner '.$suffix,
            'email' => 'conc-partner-'.$suffix.'@example.test',
            'mobile_number' => '98'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => 'Secret123!',
            'vehicle_type' => 'scooter',
            'vehicle_registration_number' => 'KA01CC'.random_int(1000, 9999),
            'is_active' => true,
            'availability_status' => 'available',
        ], [$serviceArea->id], $store->id);
        $partnerUser = $partner->user;

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $customer = CustomerProfile::create(['user_id' => $custUser->id, 'customer_code' => 'CUST-'.uniqid()]);
        $address = CustomerAddress::create([
            'customer_profile_id' => $customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Test',
            'recipient_mobile' => '9000000001',
            'address_line_1' => 'Main St',
            'pincode' => '560099',
            'is_default' => true,
        ]);

        $cat = Category::create(['name' => 'Cat '.$suffix, 'slug' => 'cat-'.$suffix, 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Conc Product '.$suffix,
            'slug' => 'conc-prod-'.$suffix,
            'sku' => 'SKU-'.$suffix,
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 60000,
            'selling_price_paise' => 55000,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjustStock($admin, $store, $product, 'opening_stock', '20', 'Initial');

        $order = app(OrderService::class)->createManualOrder($admin, [
            'customer_profile_id' => $customer->id,
            'customer_address_id' => $address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $product->id, 'quantity' => '2']],
        ]);

        // 1. Concurrent payment processing with same idempotency key
        $basePath = base_path();
        $sandboxGateway = $this->sandboxGatewayBootstrap();
        $idemKey = 'conc-pay-'.$suffix;
        $payScript = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
{$sandboxGateway}
\$actor = App\Models\User::findOrFail({$admin->id});
\$order = App\Models\Order::findOrFail({$order->id});
try {
    \$p = app(App\Services\OrderPaymentService::class)->processPayment(\$actor, \$order, App\Enums\OrderPaymentMethod::Upi, '{$idemKey}');
    echo 'OK:' . \$p->id;
} catch (Throwable \$e) {
    echo 'ERR:' . \$e->getMessage();
}
PHP;

        $outcomes = $this->runParallelPhp([$payScript, $payScript]);
        $this->assertCount(2, $outcomes);
        foreach ($outcomes as $outcome) {
            $this->assertStringStartsWith('OK:', $outcome, 'Payment worker failed: '.implode(' | ', $outcomes));
        }
        $this->assertSame(1, OrderPayment::where('order_id', $order->id)->count());

        // Move order to ready_for_dispatch + partner assigned
        $fulfillment = app(OrderFulfillmentService::class);
        $fulfillment->startPacking($admin, $order->fresh());
        $fulfillment->markReadyForDispatch($admin, $order->fresh());
        app(OrderDeliveryService::class)->assignPartner($admin, $order->fresh(), $partner);

        // 2. Concurrent cancelOrder vs dispatchOrder race -> exactly ONE succeeds
        $cancelScript = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
{$sandboxGateway}
\$actor = App\Models\User::findOrFail({$admin->id});
\$order = App\Models\Order::findOrFail({$order->id});
try {
    app(App\Services\OrderFulfillmentService::class)->cancelOrder(\$actor, \$order, 'Race cancel');
    echo 'CANCEL_OK';
} catch (Throwable \$e) {
    echo 'CANCEL_ERR';
}
PHP;

        $dispatchScript = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
{$sandboxGateway}
\$actor = App\Models\User::findOrFail({$partnerUser->id});
\$order = App\Models\Order::findOrFail({$order->id});
try {
    app(App\Services\OrderDeliveryService::class)->dispatchOrder(\$actor, \$order);
    echo 'DISPATCH_OK';
} catch (Throwable \$e) {
    echo 'DISPATCH_ERR';
}
PHP;

        $raceOutcomes = $this->runParallelPhp([$cancelScript, $dispatchScript]);
        $okCount = collect($raceOutcomes)->filter(fn (string $out): bool => str_ends_with($out, '_OK'))->count();
        $this->assertSame(1, $okCount, 'Exactly one of cancel or dispatch must succeed: '.implode(' | ', $raceOutcomes));

        $finalOrder = $order->fresh();
        $this->assertTrue(
            ($finalOrder->order_status === OrderStatus::Cancelled && $finalOrder->inventory_deducted_at === null)
            || ($finalOrder->delivery_status === OrderDeliveryStatus::OutForDelivery && $finalOrder->inventory_deducted_at !== null)
        );
    }

    /**
     * Worker bootstrap lines: the testing-only sandbox gateway (as in RefundConcurrencyTest) plus a hard
     * stop unless the worker runs in APP_ENV=testing on naatibasket_test with the sandbox gateway bound,
     * so a worker can never reach the real Razorpay API.
     */
    private function sandboxGatewayBootstrap(): string
    {
        return <<<'PHP'
$app['config']->set('payment.gateway', 'sandbox');
$app->forgetInstance(App\Contracts\PaymentGatewayInterface::class);
if (! $app->environment('testing')
    || Illuminate\Support\Facades\DB::selectOne('select database() as d')->d !== 'naatibasket_test'
    || ! $app->make(App\Contracts\PaymentGatewayInterface::class)->isSandbox()) {
    echo 'ERR:unsafe-environment';
    exit(0);
}
Illuminate\Support\Facades\Http::preventStrayRequests();
PHP;
    }

    /**
     * @param  array<int, string>  $scripts
     * @return array<int, string>
     */
    private function runParallelPhp(array $scripts): array
    {
        $procs = [];
        $pipesList = [];
        $env = array_merge($_ENV, [
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'naatibasket_test',
        ]);

        foreach ($scripts as $script) {
            $proc = proc_open(
                ['php', '-r', $script],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );
            $procs[] = $proc;
            $pipesList[] = $pipes;
        }

        $results = [];
        foreach ($procs as $i => $proc) {
            $stdout = stream_get_contents($pipesList[$i][1]);
            $stderr = stream_get_contents($pipesList[$i][2]);
            fclose($pipesList[$i][1]);
            fclose($pipesList[$i][2]);
            proc_close($proc);
            $results[] = trim($stdout !== '' ? $stdout : $stderr);
        }

        return $results;
    }
}
