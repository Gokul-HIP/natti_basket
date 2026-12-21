<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderRefundStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\OrderRefundEvent;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real parallel PHP processes against committed rows, so row locks are actually contended.
 * Every row created here is removed again in tearDown.
 */
class RefundConcurrencyTest extends TestCase
{
    /** @var array<string, int> */
    private array $maxIds = [];

    /** @var array<string, list<string>> */
    private array $stringIds = [];

    /** @var list<array<string, mixed>> */
    private array $sequenceSnapshot = [];

    /** @var array<string, int> */
    private array $otherTableCounts = [];

    private int $userMaxId = 0;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        Artisan::call('migrate', ['--force' => true]);

        $this->snapshotDatabase();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
    }

    protected function tearDown(): void
    {
        $this->restoreDatabase();
        parent::tearDown();
    }

    public function test_concurrent_refund_requests_can_never_exceed_the_captured_amount(): void
    {
        $order = $this->paidOrder();
        $captured = $this->captured($order);
        $sixtyPercent = intdiv($captured * 6, 10);

        $outcomes = $this->runParallel(4, fn (int $i): string => sprintf(
            '$r = $app->make(App\Services\OrderRefundService::class)->requestRefund(App\Models\User::findOrFail(%d), App\Models\Order::findOrFail(%d), %d, "Worker %d", "manual", "conc-over-%d", false); echo "OK:" . $r->id;',
            $this->admin->id,
            $order->id,
            $sixtyPercent,
            $i,
            $i,
        ));

        $this->assertSame(1, collect($outcomes)->filter(fn (string $o): bool => str_starts_with($o, 'OK:'))->count(), implode(', ', $outcomes));
        $this->assertSame(3, collect($outcomes)->filter(fn (string $o): bool => $o === 'ERR:Illuminate\Validation\ValidationException')->count(), implode(', ', $outcomes));
        $this->assertLessThanOrEqual($captured, (int) OrderRefund::query()->where('order_id', $order->id)->sum('amount_paise'));
    }

    public function test_concurrent_requests_with_the_same_idempotency_key_create_one_refund(): void
    {
        $order = $this->paidOrder();

        $outcomes = $this->runParallel(4, fn (): string => sprintf(
            '$r = $app->make(App\Services\OrderRefundService::class)->requestRefund(App\Models\User::findOrFail(%d), App\Models\Order::findOrFail(%d), 10000, "Same key", "manual", "conc-same-key", false); echo "OK:" . $r->id;',
            $this->admin->id,
            $order->id,
        ));

        $this->assertCount(1, array_unique($outcomes), implode(', ', $outcomes));
        $this->assertStringStartsWith('OK:', $outcomes[0]);
        $this->assertSame(1, OrderRefund::query()->where('order_id', $order->id)->count());
    }

    public function test_concurrent_processing_of_one_refund_calls_the_gateway_once(): void
    {
        $order = $this->paidOrder();
        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $order, $this->captured($order), 'Process race', 'manual', 'conc-process', false);

        $outcomes = $this->runParallel(4, fn (): string => sprintf(
            '$r = $app->make(App\Services\OrderRefundService::class)->approveAndProcessRefund(App\Models\User::findOrFail(%d), App\Models\OrderRefund::findOrFail(%d), [], false); echo "OK:" . $r->status->value;',
            $this->admin->id,
            $refund->id,
        ));

        foreach ($outcomes as $outcome) {
            $this->assertContains($outcome, ['OK:processed', 'ERR:Illuminate\Validation\ValidationException'], implode(', ', $outcomes));
        }

        $fresh = $refund->fresh();
        $this->assertSame(OrderRefundStatus::Processed, $fresh->status);
        $this->assertSame(1, $fresh->retry_count);
        $this->assertSame(1, OrderRefundEvent::query()->where('order_refund_id', $refund->id)->whereIn('event_type', ['processing', 'retry_processing'])->count());
        $this->assertSame(1, OrderRefundEvent::query()->where('order_refund_id', $refund->id)->where('event_type', 'processed')->count());
    }

    private function paidOrder(): Order
    {
        $city = City::create(['name' => 'ConcRefund_'.uniqid(), 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'ConcArea', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Conc Zone',
            'pincode' => '570099',
            'is_active' => true,
            'is_serviceable' => true,
        ]);
        $store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Conc Refund Store',
            'contact_person' => 'Manager',
            'mobile_number' => '9876543444',
            'address' => '1 Conc Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ], [$serviceArea->id]);

        $customerUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customerUser->assignRole(CustomerRole::Customer->value);
        $customer = CustomerProfile::create(['user_id' => $customerUser->id, 'customer_code' => 'CUST-'.uniqid()]);
        $address = CustomerAddress::create([
            'customer_profile_id' => $customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Conc',
            'recipient_mobile' => '9988776611',
            'address_line_1' => '1st Main',
            'pincode' => '570099',
            'is_default' => true,
        ]);

        $category = Category::create(['name' => 'ConcCat_'.uniqid(), 'slug' => 'conc-cat-'.uniqid(), 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Conc Chicken',
            'slug' => 'conc-chicken-'.uniqid(),
            'sku' => 'NB-CONC-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 65000,
            'selling_price_paise' => 60000,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjustStock($this->admin, $store, $product, 'opening_stock', '10', 'Stock');

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $customer->id,
            'customer_address_id' => $address->id,
            'assigned_store_id' => $store->id,
            'items' => [['product_id' => $product->id, 'quantity' => '2']],
        ]);
        app(OrderPaymentService::class)->processPayment($this->admin, $order, OrderPaymentMethod::Upi, 'conc-pay-'.uniqid());

        return $order->fresh();
    }

    private function captured(Order $order): int
    {
        return (int) $order->payments()->where('status', 'paid')->value('captured_amount_paise');
    }

    /**
     * @param  callable(int): string  $bodyBuilder
     * @return list<string>
     */
    private function runParallel(int $count, callable $bodyBuilder): array
    {
        $bootstrap = 'putenv("APP_ENV=testing"); putenv("DB_DATABASE=naatibasket_test"); putenv("CACHE_STORE=array"); putenv("QUEUE_CONNECTION=sync"); putenv("MAIL_MAILER=array"); putenv("BROADCAST_CONNECTION=log");'
            .' require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();'
            .' $app["config"]->set("payment.gateway", "sandbox"); $app->forgetInstance(App\Contracts\PaymentGatewayInterface::class);'
            .' if (! $app->environment("testing") || Illuminate\Support\Facades\DB::selectOne("select database() as d")->d !== "naatibasket_test" || ! $app->make(App\Contracts\PaymentGatewayInterface::class)->isSandbox()) { echo "ERR:unsafe-environment"; exit(0); }'
            .' Illuminate\Support\Facades\Http::preventStrayRequests();';

        $processes = [];
        $pipesList = [];

        for ($i = 0; $i < $count; $i++) {
            $script = $bootstrap.' try { '.$bodyBuilder($i).' } catch (Throwable $e) { echo "ERR:" . get_class($e); }';
            $proc = proc_open(['php', '-r', $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $processes[] = $proc;
            $pipesList[] = $pipes;
        }

        $outputs = [];
        foreach ($processes as $index => $proc) {
            $stdout = trim((string) stream_get_contents($pipesList[$index][1]));
            $stderr = trim((string) stream_get_contents($pipesList[$index][2]));
            fclose($pipesList[$index][1]);
            fclose($pipesList[$index][2]);
            $this->assertSame(0, proc_close($proc), "Worker {$index} failed: {$stderr}");
            $outputs[] = $stdout;
        }

        $this->assertNotContains('ERR:unsafe-environment', $outputs);

        return $outputs;
    }

    private function snapshotDatabase(): void
    {
        $this->maxIds = [];
        $this->stringIds = [];

        foreach ($this->tablesWithIdColumn() as $table => $isInteger) {
            if ($isInteger) {
                $this->maxIds[$table] = (int) DB::table($table)->max('id');
            } else {
                $this->stringIds[$table] = DB::table($table)->pluck('id')->all();
            }
        }

        $this->otherTableCounts = [];
        foreach ($this->tablesWithoutIdColumn() as $table) {
            $this->otherTableCounts[$table] = DB::table($table)->count();
        }

        $this->userMaxId = $this->maxIds['users'] ?? 0;
        $this->sequenceSnapshot = DB::table('sequence_counters')->get()->map(fn ($row): array => (array) $row)->all();
    }

    private function restoreDatabase(): void
    {
        if ($this->maxIds === []) {
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($this->maxIds as $table => $maxId) {
                DB::table($table)->where('id', '>', $maxId)->delete();
            }

            foreach ($this->stringIds as $table => $ids) {
                DB::table($table)->whereNotIn('id', $ids)->delete();
            }

            foreach (['model_has_roles', 'model_has_permissions'] as $pivot) {
                DB::table($pivot)->where('model_type', User::class)->where('model_id', '>', $this->userMaxId)->delete();
            }
            DB::table('role_has_permissions')->where('role_id', '>', $this->maxIds['roles'] ?? 0)->delete();

            DB::table('sequence_counters')->delete();
            foreach ($this->sequenceSnapshot as $row) {
                DB::table('sequence_counters')->insert($row);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $leftovers = [];
        foreach ($this->otherTableCounts as $table => $count) {
            if (DB::table($table)->count() !== $count) {
                $leftovers[] = $table;
            }
        }
        $this->assertSame([], $leftovers, 'Concurrency test left rows behind.');
    }

    /**
     * @return list<string>
     */
    private function tablesWithoutIdColumn(): array
    {
        return collect(DB::select(
            "select table_name as t from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"
        ))->pluck('t')->diff(array_keys($this->tablesWithIdColumn()))->diff(['migrations', 'sessions', 'cache', 'cache_locks'])->values()->all();
    }

    /**
     * @return array<string, bool> table name => whether the id column is an integer
     */
    private function tablesWithIdColumn(): array
    {
        return collect(DB::select(
            "select table_name as t, data_type as dt from information_schema.columns where table_schema = database() and column_name = 'id' and table_name <> 'migrations'"
        ))->mapWithKeys(fn (object $row): array => [$row->t => in_array($row->dt, ['int', 'bigint', 'smallint', 'mediumint', 'tinyint'], true)])->all();
    }
}
