<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\InventoryMovementType;
use App\Enums\UnitOfMeasure;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferOperation;
use App\Models\InventoryTransferReceipt;
use App\Models\InventoryTransferReconciliation;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\InventoryTransferService;
use App\Services\LocalStoreService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase7InventoryConcurrencyTest extends TestCase
{
    public function test_concurrent_deductions_and_idempotent_receipt_and_reconciliation_under_parallel_processes(): void
    {
        $this->seed(RoleSeeder::class);

        $testDb = (string) config('database.connections.mysql.database');
        $this->assertSame('naatibasket_test', $testDb);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = City::create(['name' => 'ConcInvCity_'.uniqid(), 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $areaA = Area::create(['city_id' => $city->id, 'name' => 'AreaA', 'is_active' => true]);
        $areaB = Area::create(['city_id' => $city->id, 'name' => 'AreaB', 'is_active' => true]);

        $storeService = app(LocalStoreService::class);
        $storeA = $storeService->create($admin, [
            'name' => 'Conc Store A',
            'contact_person' => 'A',
            'mobile_number' => '9876543111',
            'email' => 'conca_'.uniqid().'@naatibasket.test',
            'address' => '1 St',
            'city_id' => $city->id,
            'area_id' => $areaA->id,
        ]);
        $storeB = $storeService->create($admin, [
            'name' => 'Conc Store B',
            'contact_person' => 'B',
            'mobile_number' => '9876543222',
            'email' => 'concb_'.uniqid().'@naatibasket.test',
            'address' => '2 St',
            'city_id' => $city->id,
            'area_id' => $areaB->id,
        ]);

        $cat = Category::create(['name' => 'ConcCat_'.uniqid(), 'slug' => 'conccat-'.uniqid(), 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'NB-CONC-'.uniqid(),
            'name' => 'Conc Tomato',
            'slug' => 'conc-tom-'.uniqid(),
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 5000,
            'is_active' => true,
        ]);

        $invService = app(InventoryService::class);
        $trfService = app(InventoryTransferService::class);

        // 1. Concurrent deductions: 10.000 available, 3 workers try to deduct 6.000 each -> only 1 succeeds
        $invService->adjustStock($admin, $storeA, $product, InventoryMovementType::OpeningStock->value, '30.000', 'Initial');

        $envSetup = sprintf('putenv("DB_DATABASE=%s"); $_ENV["DB_DATABASE"]="%s"; $_SERVER["DB_DATABASE"]="%s"; ', $testDb, $testDb, $testDb);
        $basePath = base_path();

        // Dispatch a 20.000 transfer first so storeA has 10.000 left
        $transfer = $trfService->requestTransfer($admin, $storeA, $storeB, [
            ['product_id' => $product->id, 'quantity' => '20.000'],
        ]);
        $transfer = $trfService->approve($admin, $transfer);
        $transfer = $trfService->dispatch($admin, $transfer);
        $item = $transfer->items->first();

        $deductOutcomes = $this->runParallel($basePath, 3, fn (int $i): string => $envSetup.sprintf(
            'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); try { $svc = $app->make(App\Services\InventoryService::class); $actor = App\Models\User::findOrFail(%d); $store = App\Models\LocalStore::findOrFail(%d); $prod = App\Models\Product::findOrFail(%d); $svc->adjustStock($actor, $store, $prod, "manual_deduction", "6.000", "Worker %d"); echo "OK"; } catch (Throwable $e) { echo "ERR:" . get_class($e); }',
            $admin->id,
            $storeA->id,
            $product->id,
            $i
        ));

        $this->assertSame(1, collect($deductOutcomes)->filter(fn (string $o) => $o === 'OK')->count(), implode(', ', $deductOutcomes));
        $this->assertSame('4.000', StoreInventory::where('local_store_id', $storeA->id)->where('product_id', $product->id)->value('quantity_on_hand'));

        // 2. Concurrent receipt with SAME idempotency_key: 2 parallel workers receive 12.000 with key-conc-rec
        $recOutcomes = $this->runParallel($basePath, 2, fn (): string => $envSetup.sprintf(
            'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $svc = $app->make(App\Services\InventoryTransferService::class); $actor = App\Models\User::findOrFail(%d); $trf = App\Models\InventoryTransfer::findOrFail(%d); $op = $svc->receive($actor, $trf, [["inventory_transfer_item_id" => %d, "quantity" => "12.000"]], "key-conc-rec"); echo $op->id;',
            $admin->id,
            $transfer->id,
            $item->id
        ));

        $this->assertCount(2, $recOutcomes);
        $this->assertSame($recOutcomes[0], $recOutcomes[1]);
        $this->assertSame(1, InventoryTransferOperation::where('inventory_transfer_id', $transfer->id)->where('operation_type', 'receipt')->count());
        $this->assertSame(1, InventoryTransferReceipt::where('inventory_transfer_id', $transfer->id)->count());
        $this->assertSame('12.000', StoreInventory::where('local_store_id', $storeB->id)->where('product_id', $product->id)->value('quantity_on_hand'));

        // 3. Concurrent reconciliation with SAME idempotency_key: 2 parallel workers return 2.000 with key-conc-recon
        $reconOutcomes = $this->runParallel($basePath, 2, fn (): string => $envSetup.sprintf(
            'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $svc = $app->make(App\Services\InventoryTransferService::class); $actor = App\Models\User::findOrFail(%d); $trf = App\Models\InventoryTransfer::findOrFail(%d); $op = $svc->reconcile($actor, $trf, [["inventory_transfer_item_id" => %d, "disposition_type" => "returned", "quantity" => "2.000", "reason" => "Returned", "confirm_physical_return" => true]], "key-conc-recon"); echo $op->id;',
            $admin->id,
            $transfer->id,
            $item->id
        ));

        $this->assertSame($reconOutcomes[0], $reconOutcomes[1]);
        $this->assertSame(1, InventoryTransferOperation::where('inventory_transfer_id', $transfer->id)->where('operation_type', 'reconciliation')->count());
        $this->assertSame(1, InventoryTransferReconciliation::where('inventory_transfer_id', $transfer->id)->count());
        $this->assertSame('6.000', StoreInventory::where('local_store_id', $storeA->id)->where('product_id', $product->id)->value('quantity_on_hand'));

        // Cleanup committed concurrency rows
        DB::table('inventory_transfer_reconciliations')->where('inventory_transfer_id', $transfer->id)->delete();
        DB::table('inventory_transfer_receipts')->where('inventory_transfer_id', $transfer->id)->delete();
        DB::table('inventory_transfer_operations')->where('inventory_transfer_id', $transfer->id)->delete();
        DB::table('inventory_movements')->where('product_id', $product->id)->delete();
        DB::table('inventory_transfer_items')->where('inventory_transfer_id', $transfer->id)->delete();
        DB::table('inventory_transfers')->where('id', $transfer->id)->delete();
        DB::table('store_inventories')->where('product_id', $product->id)->delete();
        AdminAuditLog::where('subject_id', $transfer->id)->where('subject_type', InventoryTransfer::class)->delete();
        $product->delete();
        $cat->delete();
        $storeA->delete();
        $storeB->delete();
        $areaA->delete();
        $areaB->delete();
        $city->delete();
        $admin->delete();
    }

    /**
     * @param  callable(int): string  $scriptBuilder
     * @return list<string>
     */
    private function runParallel(string $basePath, int $count, callable $scriptBuilder): array
    {
        $processes = [];
        $pipesList = [];

        for ($i = 0; $i < $count; $i++) {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open(['php', '-r', $scriptBuilder($i)], $descriptors, $pipes, $basePath);
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $processes[] = $proc;
            $pipesList[] = $pipes;
        }

        $outputs = [];
        foreach ($processes as $idx => $proc) {
            $stdout = trim((string) stream_get_contents($pipesList[$idx][1]));
            $stderr = trim((string) stream_get_contents($pipesList[$idx][2]));
            fclose($pipesList[$idx][1]);
            fclose($pipesList[$idx][2]);
            $exit = proc_close($proc);
            $this->assertSame(0, $exit, "Worker {$idx} failed: {$stderr}");
            $outputs[] = $stdout;
        }

        return $outputs;
    }
}
