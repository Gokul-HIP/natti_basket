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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase8ConcurrencyTest extends TestCase
{
    /**
     * Per-table state captured before the test: highest id (null when the table is empty or has no id
     * column) and the row count.
     *
     * Tables whose id is not an integer (for example the UUID keyed notifications table) have no
     * high-water mark, so the ids that already existed are recorded instead.
     *
     * @var array<string, array{max_id: ?int, rows: int, has_id: bool, existing_ids: ?list<string>}>
     */
    private array $baseline = [];

    protected function setUp(): void
    {
        parent::setUp();

        // This test must commit real rows so that PHP subprocesses can see them, so it cannot use
        // RefreshDatabase. Record where every table stood so tearDown removes exactly what was added.
        $this->assertSame('naatibasket_test', DB::connection()->getDatabaseName());
        $this->baseline = $this->snapshotTables();
    }

    protected function tearDown(): void
    {
        try {
            $this->removeRecordsCreatedByThisTest();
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
        $idemKey = 'conc-pay-'.$suffix;
        $payScript = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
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
     * @return array<string, array{max_id: ?int, rows: int, has_id: bool, existing_ids: ?list<string>}>
     */
    private function snapshotTables(): array
    {
        $database = DB::connection()->getDatabaseName();
        $withId = DB::table('information_schema.columns')
            ->where('table_schema', $database)
            ->where('column_name', 'id')
            ->get(['table_name', 'data_type'])
            ->mapWithKeys(fn ($column): array => [(string) $column->table_name => (string) $column->data_type]);

        // Scoped to the test database only: Schema::getTableListing() would also list other schemas.
        $tables = DB::table('information_schema.tables')
            ->where('table_schema', $database)
            ->where('table_type', 'BASE TABLE')
            ->pluck('table_name')
            ->map(fn ($name): string => (string) $name);

        $snapshot = [];
        foreach ($tables as $table) {
            if ($table === 'migrations') {
                continue;
            }

            $idType = $withId->get($table);
            $hasId = $idType !== null && in_array(strtolower($idType), ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'], true);
            $maxId = $hasId ? DB::table($table)->max('id') : null;
            $existingIds = $idType !== null && ! $hasId
                ? DB::table($table)->pluck('id')->map(fn ($id): string => (string) $id)->all()
                : null;
            $snapshot[$table] = [
                'max_id' => $maxId !== null ? (int) $maxId : null,
                'rows' => DB::table($table)->count(),
                'has_id' => $hasId,
                'existing_ids' => $existingIds,
            ];
        }

        return $snapshot;
    }

    /**
     * Delete only rows added since setUp(): everything with an id above the recorded high-water mark,
     * including rows written by the PHP subprocesses. Foreign key checks are relaxed for the duration
     * because the rows are removed table by table; nothing that existed before the test is touched.
     * Runs from tearDown(), so it also executes when an assertion or a subprocess fails.
     */
    private function removeRecordsCreatedByThisTest(): void
    {
        if ($this->baseline === []) {
            return;
        }

        $this->assertSame('naatibasket_test', DB::connection()->getDatabaseName());

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($this->baseline as $table => $before) {
                if ($before['has_id']) {
                    DB::table($table)->where('id', '>', $before['max_id'] ?? 0)->delete();
                } elseif ($before['existing_ids'] !== null) {
                    DB::table($table)->whereNotIn('id', $before['existing_ids'])->delete();
                }
            }

            // Tables without an id column (pivots) cannot be addressed by a high-water mark, so each
            // is trimmed by the foreign keys that point at rows this test created.
            $this->removeCreatedPivotRows();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $leaks = [];
        foreach ($this->snapshotTables() as $table => $after) {
            if ($after['rows'] !== $this->baseline[$table]['rows']) {
                $leaks[] = $table.' ('.$this->baseline[$table]['rows'].' -> '.$after['rows'].')';
            }
        }

        $this->assertSame([], $leaks, 'Phase8ConcurrencyTest left committed rows behind.');
    }

    /**
     * Role/permission pivots have no id column. Remove only the rows that point at users, roles or
     * permissions created after the baseline.
     */
    private function removeCreatedPivotRows(): void
    {
        $maxUserId = $this->baseline['users']['max_id'] ?? 0;
        $maxRoleId = $this->baseline['roles']['max_id'] ?? 0;
        $maxPermissionId = $this->baseline['permissions']['max_id'] ?? 0;

        foreach (['model_has_roles', 'model_has_permissions'] as $pivot) {
            if (isset($this->baseline[$pivot])) {
                DB::table($pivot)->where('model_type', User::class)->where('model_id', '>', $maxUserId)->delete();
            }
        }

        if (isset($this->baseline['role_has_permissions'])) {
            DB::table('role_has_permissions')
                ->where(fn ($query) => $query->where('role_id', '>', $maxRoleId)->orWhere('permission_id', '>', $maxPermissionId))
                ->delete();
        }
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
