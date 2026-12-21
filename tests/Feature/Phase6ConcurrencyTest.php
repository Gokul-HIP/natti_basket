<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\VehicleType;
use App\Models\Area;
use App\Models\City;
use App\Models\LocalStoreDeliveryPartner;
use App\Models\User;
use App\Services\DeliveryPartnerService;
use App\Services\LocalStoreService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RemovesCommittedTestRows;
use Tests\TestCase;

class Phase6ConcurrencyTest extends TestCase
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

    public function test_concurrent_sequence_generation_and_single_active_store_constraint_under_parallel_processes(): void
    {
        $this->seed(RoleSeeder::class);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $city = City::create([
            'name' => 'Concurrency City',
            'state' => 'Karnataka',
            'country_code' => 'IN',
            'is_active' => true,
        ]);

        $area = Area::create([
            'city_id' => $city->id,
            'name' => 'Concurrency Area',
            'is_active' => true,
        ]);

        $storeService = app(LocalStoreService::class);
        $partnerService = app(DeliveryPartnerService::class);

        $storeA = $storeService->create($admin, [
            'name' => 'Concurrency Store A',
            'contact_person' => 'Manager A',
            'mobile_number' => '9876543001',
            'email' => 'concstorea_'.uniqid().'@naatibasket.test',
            'address' => '1 Main St',
            'city_id' => $city->id,
            'area_id' => $area->id,
        ]);

        $storeB = $storeService->create($admin, [
            'name' => 'Concurrency Store B',
            'contact_person' => 'Manager B',
            'mobile_number' => '9876543002',
            'email' => 'concstoreb_'.uniqid().'@naatibasket.test',
            'address' => '2 Main St',
            'city_id' => $city->id,
            'area_id' => $area->id,
        ]);

        $partner = $partnerService->create($admin, [
            'name' => 'Concurrency Partner',
            'email' => 'concpartner_'.uniqid().'@naatibasket.test',
            'mobile_number' => '99'.random_int(10000000, 99999999),
            'password' => 'RiderPass123!',
            'vehicle_type' => VehicleType::Scooter->value,
            'vehicle_registration_number' => 'KA01CONC1',
        ]);

        // 1. Spawn 4 parallel PHP processes generating local_store_code & delivery_partner_code concurrently
        $basePath = base_path();
        $testDb = (string) config('database.connections.mysql.database');
        $this->assertSame('naatibasket_test', $testDb);
        $processes = [];
        $pipesList = [];

        $envSetup = sprintf(
            'putenv("DB_DATABASE=%s"); $_ENV["DB_DATABASE"]="%s"; $_SERVER["DB_DATABASE"]="%s"; ',
            $testDb,
            $testDb,
            $testDb
        );

        $codeScript = $envSetup.'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $svc = $app->make(App\Services\CodeSequenceService::class); echo json_encode(["store" => $svc->nextCode("local_store_code", "NB-STR-"), "partner" => $svc->nextCode("delivery_partner_code", "NB-DLP-")]);';

        for ($i = 0; $i < 4; $i++) {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open(['php', '-r', $codeScript], $descriptors, $pipes, $basePath);
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $processes[] = $proc;
            $pipesList[] = $pipes;
        }

        $storeCodes = [];
        $partnerCodes = [];

        foreach ($processes as $idx => $proc) {
            $stdout = stream_get_contents($pipesList[$idx][1]);
            $stderr = stream_get_contents($pipesList[$idx][2]);
            fclose($pipesList[$idx][1]);
            fclose($pipesList[$idx][2]);
            $exit = proc_close($proc);

            $this->assertSame(0, $exit, "Worker {$idx} failed: {$stderr}");
            $decoded = json_decode(trim($stdout), true);
            $this->assertIsArray($decoded);
            $storeCodes[] = $decoded['store'];
            $partnerCodes[] = $decoded['partner'];
        }

        $this->assertCount(4, array_unique($storeCodes));
        $this->assertCount(4, array_unique($partnerCodes));

        // 2. Spawn 2 parallel processes attempting to link the same partner to Store A and Store B simultaneously
        $linkProcs = [];
        $linkPipes = [];
        foreach ([$storeA->id, $storeB->id] as $targetStoreId) {
            $linkScript = $envSetup.sprintf(
                'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); try { $svc = $app->make(App\Services\DeliveryPartnerService::class); $actor = App\Models\User::findOrFail(%d); $store = App\Models\LocalStore::findOrFail(%d); $partner = App\Models\DeliveryPartner::findOrFail(%d); $svc->linkToStore($actor, $store, $partner); echo "LINKED"; } catch (Throwable $e) { echo "REJECTED:" . get_class($e); }',
                $admin->id,
                $targetStoreId,
                $partner->id
            );

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open(['php', '-r', $linkScript], $descriptors, $pipes, $basePath);
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $linkProcs[] = $proc;
            $linkPipes[] = $pipes;
        }

        $outcomes = [];
        foreach ($linkProcs as $idx => $proc) {
            $stdout = trim(stream_get_contents($linkPipes[$idx][1]));
            fclose($linkPipes[$idx][1]);
            fclose($linkPipes[$idx][2]);
            proc_close($proc);
            $outcomes[] = $stdout;
        }

        $linkedCount = collect($outcomes)->filter(fn (string $o) => $o === 'LINKED')->count();
        $rejectedCount = collect($outcomes)->filter(fn (string $o) => str_starts_with($o, 'REJECTED:'))->count();

        $this->assertSame(1, $linkedCount, 'Exactly one concurrent link attempt must succeed. Outcomes: '.implode(', ', $outcomes));
        $this->assertSame(1, $rejectedCount, 'Exactly one concurrent link attempt must be rejected. Outcomes: '.implode(', ', $outcomes));
        $this->assertSame(1, LocalStoreDeliveryPartner::where('delivery_partner_id', $partner->id)->where('is_active', true)->count());

        // Clean up non-RefreshDatabase records
        DB::table('local_store_delivery_partner')->where('delivery_partner_id', $partner->id)->delete();
        $partner->delete();
        $storeA->delete();
        $storeB->delete();
        $area->delete();
        $city->delete();
        $admin->delete();
    }
}
