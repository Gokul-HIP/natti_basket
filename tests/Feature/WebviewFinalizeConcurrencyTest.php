<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AddressType;
use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\CustomerPortalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real parallel PHP processes finalizing one payment attempt against committed rows, so the attempt
 * row lock and the unique attempt-to-order link are genuinely contended (callback + webhook + retries).
 * Every row created here is removed again in tearDown.
 */
class WebviewFinalizeConcurrencyTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        Artisan::call('migrate', ['--force' => true]);

        $this->snapshotDatabase();
        $this->seed(RoleSeeder::class);

        config(['payment.gateway' => 'sandbox']);
        $this->app->forgetInstance(PaymentGatewayInterface::class);
    }

    protected function tearDown(): void
    {
        $this->restoreDatabase();

        parent::tearDown();
    }

    public function test_parallel_finalize_calls_for_one_payment_create_exactly_one_order(): void
    {
        $attempt = $this->openAttempt();
        $customer = $attempt->customerProfile->user;

        $outcomes = $this->runParallel(4, fn (): string => sprintf(
            '$r = $app->make(App\Services\CheckoutPaymentAttemptService::class)->acceptVerifiedCapture(App\Models\User::findOrFail(%d), App\Models\CheckoutPaymentAttempt::findOrFail(%d), "pay_conc_one", %d, "INR", ["id" => "pay_conc_one", "status" => "captured"], "webhook"); echo "OK:" . $r["outcome"];',
            $customer->id,
            $attempt->id,
            $attempt->amount_paise,
        ));

        sort($outcomes);
        $this->assertSame(['OK:duplicate', 'OK:duplicate', 'OK:duplicate', 'OK:won'], $outcomes, implode(', ', $outcomes));

        $fresh = $attempt->fresh();
        $this->assertSame(CheckoutPaymentAttemptStatus::Completed, $fresh->status);
        $this->assertSame(1, Order::query()->where('customer_profile_id', $attempt->customer_profile_id)->count());
        $this->assertSame(1, OrderPayment::query()->where('order_id', Order::query()->sole()->id)->count());
        $this->assertSame((int) Order::query()->sole()->id, (int) $fresh->order_id);
        $this->assertSame((int) $attempt->amount_paise, (int) Order::query()->sole()->payable_amount_paise);
    }

    public function test_parallel_finalize_with_different_payment_ids_still_creates_one_order(): void
    {
        $attempt = $this->openAttempt();
        $customer = $attempt->customerProfile->user;

        $outcomes = $this->runParallel(4, fn (int $i): string => sprintf(
            '$r = $app->make(App\Services\CheckoutPaymentAttemptService::class)->acceptVerifiedCapture(App\Models\User::findOrFail(%d), App\Models\CheckoutPaymentAttempt::findOrFail(%d), "pay_conc_%d", %d, "INR", ["id" => "pay_conc_%d", "status" => "captured"], "webhook"); echo "OK:" . $r["outcome"];',
            $customer->id,
            $attempt->id,
            $i,
            $attempt->amount_paise,
            $i,
        ));

        $this->assertSame(1, collect($outcomes)->filter(fn (string $outcome): bool => $outcome === 'OK:won')->count(), implode(', ', $outcomes));
        $this->assertSame(1, Order::query()->where('customer_profile_id', $attempt->customer_profile_id)->count());
        $this->assertSame(CheckoutPaymentAttemptStatus::Completed, $attempt->fresh()->status);
    }

    private function openAttempt(): CheckoutPaymentAttempt
    {
        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Conc Webview', '+9198765'.random_int(10000, 99999));

        $city = City::create(['name' => 'ConcWv_'.uniqid(), 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'ConcWvArea', 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'area_id' => $area->id,
            'pincode' => '5605'.random_int(10, 99),
            'delivery_charge_paise' => 3500,
            'is_active' => true,
        ]);
        $store = LocalStore::create([
            'store_code' => 'CWV'.random_int(1000, 9999),
            'name' => 'Conc Webview Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500997',
            'email' => 'concwv@naatibasket.test',
            'address' => 'Hub Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        $address = CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Conc Webview',
            'recipient_mobile' => '9876500997',
            'address_line_1' => '1 Conc Lane',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);

        $category = Category::create(['name' => 'ConcWvCat_'.uniqid(), 'slug' => 'conc-wv-cat-'.uniqid(), 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Conc Webview Rice',
            'slug' => 'conc-wv-rice-'.uniqid(),
            'sku' => 'CWV-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 130000,
            'selling_price_paise' => 120000,
            'is_active' => true,
            'short_description' => 'Conc',
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 120000,
            'actual_price_paise' => 130000,
            'is_default' => true,
            'display_order' => 1,
        ]);
        StoreInventory::query()->create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '20.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        app(CartService::class)->add($profile->user, $product->id, $package->id, 1);

        $started = app(CheckoutPaymentAttemptService::class)->initiate($profile->user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => now()->addDays(2)->toDateString(),
            'delivery_slot' => 'morning',
            'payment_method' => 'upi',
            'idempotency_key' => 'conc-finalize-'.uniqid(),
        ]);

        return $started['attempt']->load('customerProfile.user');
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
            $script = $bootstrap.' try { '.$bodyBuilder($i).' } catch (Throwable $e) { echo "ERR:" . get_class($e) . ":" . $e->getMessage(); }';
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
