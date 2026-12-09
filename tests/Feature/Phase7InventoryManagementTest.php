<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\InventoryDispositionType;
use App\Enums\InventoryMovementType;
use App\Enums\InventoryOperationType;
use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryTransferStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Inventory\Index as InventoryIndex;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\InventoryMovement;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferOperation;
use App\Models\InventoryTransferReceipt;
use App\Models\InventoryTransferReconciliation;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StaffProfile;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\InventoryTransferService;
use App\Services\LocalStoreService;
use App\Services\StoreStaffService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class Phase7InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $orderManager;

    private LocalStore $storeA;

    private LocalStore $storeB;

    private Product $tomatoKg;

    private Product $onionPiece;

    private Product $corianderBunch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->superAdmin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->superAdmin->assignRole(AdminRole::SuperAdmin->value);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->orderManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->orderManager->assignRole(AdminRole::OrderManager->value);

        $this->actingAs($this->admin);

        $city = City::create(['name' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $areaA = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $areaB = Area::create(['city_id' => $city->id, 'name' => 'Koramangala', 'is_active' => true]);

        $storeService = app(LocalStoreService::class);
        $this->storeA = $storeService->create($this->admin, [
            'name' => 'Store A Hub',
            'contact_person' => 'Lead A',
            'mobile_number' => '9876500001',
            'email' => 'storea@naatibasket.test',
            'address' => '100 Ft Rd',
            'city_id' => $city->id,
            'area_id' => $areaA->id,
        ]);

        $this->storeB = $storeService->create($this->admin, [
            'name' => 'Store B Hub',
            'contact_person' => 'Lead B',
            'mobile_number' => '9876500002',
            'email' => 'storeb@naatibasket.test',
            'address' => '80 Ft Rd',
            'city_id' => $city->id,
            'area_id' => $areaB->id,
        ]);

        $category = Category::create([
            'name' => 'Fresh Vegetables',
            'slug' => 'fresh-vegetables',
            'is_active' => true,
        ]);

        $this->tomatoKg = Product::create([
            'category_id' => $category->id,
            'sku' => 'NB-TOM-1KG',
            'name' => 'Tomato',
            'slug' => 'tomato-1kg',
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 5000,
            'is_active' => true,
        ]);

        $this->onionPiece = Product::create([
            'category_id' => $category->id,
            'sku' => 'NB-ONI-1PC',
            'name' => 'Onion',
            'slug' => 'onion-1pc',
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Piece->value,
            'selling_price_paise' => 1000,
            'actual_price_paise' => 1200,
            'is_active' => true,
        ]);

        $this->corianderBunch = Product::create([
            'category_id' => $category->id,
            'sku' => 'NB-COR-1BN',
            'name' => 'Coriander',
            'slug' => 'coriander-1bn',
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch->value,
            'selling_price_paise' => 1500,
            'actual_price_paise' => 2000,
            'is_active' => true,
        ]);
    }

    public function test_exact_quantity_validation_stock_workflows_and_immutability(): void
    {
        $service = app(InventoryService::class);

        // Whole-count unit rejects fractional quantity before DB writes
        try {
            $service->adjustStock($this->admin, $this->storeA, $this->onionPiece, InventoryMovementType::OpeningStock->value, '12.5', 'Initial count');
            $this->fail('Expected ValidationException for fractional piece quantity.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }

        // Weight unit allows up to 3 decimal places with exact milli-unit arithmetic
        $invTom = $service->adjustStock($this->admin, $this->storeA, $this->tomatoKg, InventoryMovementType::OpeningStock->value, '25.375', 'Opening stock', '10.000');
        $this->assertSame('25.375', $invTom->quantity_on_hand);
        $this->assertSame('10.000', $invTom->low_stock_threshold);

        // Deduct wastage & damage
        $invTom = $service->adjustStock($this->admin, $this->storeA, $this->tomatoKg, InventoryMovementType::Wastage->value, '5.125', 'Spoiled batch');
        $this->assertSame('20.250', $invTom->quantity_on_hand);

        // Insufficient stock rejected
        try {
            $service->adjustStock($this->admin, $this->storeA, $this->tomatoKg, InventoryMovementType::ManualDeduction->value, '25.000', 'Too much');
            $this->fail('Expected ValidationException for insufficient stock.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }

        // Physical reconciliation down to 8.000 triggers low stock alert (threshold 10.000)
        $invTom = $service->reconcilePhysicalCount($this->admin, $this->storeA, $this->tomatoKg, '8.000', 'Cycle count');
        $this->assertSame('8.000', $invTom->quantity_on_hand);
        $this->assertTrue($invTom->isLowStock());
        $this->assertSame(1, StoreInventory::query()->lowStock()->count());

        // InventoryMovement is strictly immutable
        $movement = InventoryMovement::query()->firstOrFail();
        $this->expectException(LogicException::class);
        $movement->update(['reason' => 'Tampered']);
    }

    public function test_reservation_release_audit_and_db_reserved_lte_on_hand_constraint(): void
    {
        $service = app(InventoryService::class);
        $inv = $service->adjustStock($this->admin, $this->storeA, $this->onionPiece, InventoryMovementType::OpeningStock->value, '100', 'Opening onions');

        // Reserve 30 pieces
        $res = $service->reserve($this->admin, $this->storeA, $this->onionPiece, '30', 'Order prep hold', 'manual_hold', 1);
        $inv->refresh();
        $this->assertSame('100.000', $inv->quantity_on_hand);
        $this->assertSame('30.000', $inv->reserved_quantity);
        $this->assertSame('70.000', $inv->availableQuantity());
        $this->assertSame(InventoryReservationStatus::Active, $res->status);

        // Physical count below reserved_quantity (30) rejected
        try {
            $service->reconcilePhysicalCount($this->admin, $this->storeA, $this->onionPiece, '20', 'Count below reserved');
            $this->fail('Expected ValidationException when counting below reserved.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('counted_quantity', $e->errors());
        }

        // DB CHECK constraint enforces reserved_quantity <= quantity_on_hand
        try {
            DB::table('store_inventories')->where('id', $inv->id)->update(['reserved_quantity' => '101.000']);
            $this->fail('Expected QueryException for reserved_quantity > quantity_on_hand.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Release reservation restores available stock and logs audit
        $released = $service->releaseReservation($this->admin, $res, 'Hold released');
        $inv->refresh();
        $this->assertSame('0.000', $inv->reserved_quantity);
        $this->assertSame('100.000', $inv->availableQuantity());
        $this->assertSame(InventoryReservationStatus::Released, $released->status);

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'inventory.stock_reserved', 'subject_id' => $res->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'inventory.reservation_released', 'subject_id' => $res->id]);
    }

    public function test_cumulative_receipts_multi_step_reconciliation_and_request_level_idempotency(): void
    {
        $invService = app(InventoryService::class);
        $trfService = app(InventoryTransferService::class);

        $invService->adjustStock($this->admin, $this->storeA, $this->tomatoKg, InventoryMovementType::OpeningStock->value, '50.000', 'Stock A');
        $invService->adjustStock($this->admin, $this->storeA, $this->onionPiece, InventoryMovementType::OpeningStock->value, '40', 'Stock A');

        $transfer = $trfService->requestTransfer($this->admin, $this->storeA, $this->storeB, [
            ['product_id' => $this->tomatoKg->id, 'quantity' => '20.000'],
            ['product_id' => $this->onionPiece->id, 'quantity' => '10'],
        ], 'Morning replenishment');

        $transfer = $trfService->approve($this->admin, $transfer);
        $transfer = $trfService->dispatch($this->admin, $transfer);

        $itemTom = $transfer->items->firstWhere('product_id', $this->tomatoKg->id);
        $itemOni = $transfer->items->firstWhere('product_id', $this->onionPiece->id);

        // Source deducted immediately; destination untouched while in transit
        $this->assertSame('30.000', StoreInventory::where('local_store_id', $this->storeA->id)->where('product_id', $this->tomatoKg->id)->value('quantity_on_hand'));
        $this->assertNull(StoreInventory::where('local_store_id', $this->storeB->id)->where('product_id', $this->tomatoKg->id)->first());
        $this->assertSame('20.000', $itemTom->unresolvedInTransitQuantity());

        // Cannot cancel once dispatched
        try {
            $trfService->cancel($this->admin, $transfer, 'Too late');
            $this->fail('Expected ValidationException cancelling dispatched transfer.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // First multi-item receipt: Tomato +12, Onion +10 -> partially_received (8 Tomato unresolved)
        $op1 = $trfService->receive($this->admin, $transfer, [
            ['inventory_transfer_item_id' => $itemTom->id, 'quantity' => '12.000', 'discrepancy_reason' => 'Short by 8'],
            ['inventory_transfer_item_id' => $itemOni->id, 'quantity' => '10'],
        ], 'key-rec-1', 'Batch 1');

        $this->assertSame(InventoryTransferStatus::PartiallyReceived, $op1->resulting_status);
        $this->assertSame('12.000', StoreInventory::where('local_store_id', $this->storeB->id)->where('product_id', $this->tomatoKg->id)->value('quantity_on_hand'));
        $this->assertSame('10.000', StoreInventory::where('local_store_id', $this->storeB->id)->where('product_id', $this->onionPiece->id)->value('quantity_on_hand'));

        $movCountAfterOp1 = InventoryMovement::count();
        $recCountAfterOp1 = InventoryTransferReceipt::count();
        $auditCountAfterOp1 = AdminAuditLog::where('subject_type', InventoryTransfer::class)->where('subject_id', $transfer->id)->count();

        // Retry SAME key-rec-1 with reversed item array order (identical canonical payload) -> exact idempotent replay
        $op1Replay = $trfService->receive($this->admin, $transfer->fresh(), [
            ['inventory_transfer_item_id' => $itemOni->id, 'quantity' => '10'],
            ['inventory_transfer_item_id' => $itemTom->id, 'quantity' => '12.000', 'discrepancy_reason' => 'Short by 8'],
        ], 'key-rec-1', 'Batch 1');

        $this->assertSame($op1->id, $op1Replay->id);
        $this->assertSame($movCountAfterOp1, InventoryMovement::count());
        $this->assertSame($recCountAfterOp1, InventoryTransferReceipt::count());
        $this->assertSame($auditCountAfterOp1, AdminAuditLog::where('subject_type', InventoryTransfer::class)->where('subject_id', $transfer->id)->count());
        $this->assertSame('12.000', StoreInventory::where('local_store_id', $this->storeB->id)->where('product_id', $this->tomatoKg->id)->value('quantity_on_hand'));

        // Reusing key-rec-1 with CHANGED payload (different qty or different item) MUST fail
        try {
            $trfService->receive($this->admin, $transfer->fresh(), [
                ['inventory_transfer_item_id' => $itemTom->id, 'quantity' => '5.000'],
            ], 'key-rec-1');
            $this->fail('Expected ValidationException for reusing idempotency key with changed payload.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('idempotency_key', $e->errors());
        }

        // Second legitimate incremental receipt with new key: +6 Tomato (total received 18, 2 unresolved)
        $op2 = $trfService->receive($this->admin, $transfer->fresh(), [
            ['inventory_transfer_item_id' => $itemTom->id, 'quantity' => '6.000'],
        ], 'key-rec-2', 'Batch 2');
        $this->assertSame('18.000', StoreInventory::where('local_store_id', $this->storeB->id)->where('product_id', $this->tomatoKg->id)->value('quantity_on_hand'));
        $this->assertSame('2.000', $itemTom->fresh()->unresolvedInTransitQuantity());

        // Multi-step reconciliation on the 2 unresolved Tomato units:
        // Step 1 (using same key string 'key-rec-1' but for 'reconciliation' operation_type -> allowed as separate op!):
        // Mark 1.000 as lost (stays partially_received, 1.000 unresolved)
        $reconOp1 = $trfService->reconcile($this->admin, $transfer->fresh(), [[
            'inventory_transfer_item_id' => $itemTom->id,
            'disposition_type' => InventoryDispositionType::Lost->value,
            'quantity' => '1.000',
            'reason' => 'Dropped box',
        ]], 'key-rec-1');

        $this->assertSame(InventoryOperationType::Reconciliation, $reconOp1->operation_type);
        $this->assertSame(InventoryTransferStatus::PartiallyReceived, $reconOp1->resulting_status);
        $this->assertSame('1.000', $itemTom->fresh()->unresolvedInTransitQuantity());

        // Retry reconciliation with same key & payload -> idempotent replay
        $reconOp1Replay = $trfService->reconcile($this->admin, $transfer->fresh(), [[
            'inventory_transfer_item_id' => $itemTom->id,
            'disposition_type' => InventoryDispositionType::Lost->value,
            'quantity' => '1.000',
            'reason' => 'Dropped box',
        ]], 'key-rec-1');
        $this->assertSame($reconOp1->id, $reconOp1Replay->id);

        // Returned without confirm_physical_return = true MUST fail & leave zero orphaned operation rows
        $opCountBeforeFail = InventoryTransferOperation::count();
        try {
            $trfService->reconcile($this->admin, $transfer->fresh(), [[
                'inventory_transfer_item_id' => $itemTom->id,
                'disposition_type' => InventoryDispositionType::Returned->value,
                'quantity' => '1.000',
                'reason' => 'Returned to source',
                'confirm_physical_return' => false,
            ]], 'key-recon-fail');
            $this->fail('Expected ValidationException when physical return is not confirmed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dispositions', $e->errors());
        }
        $this->assertSame($opCountBeforeFail, InventoryTransferOperation::count());

        // Step 2: Confirm 0.500 returned + 0.500 damaged -> credits source +0.500 ONLY, damaged never credited, transitions to reconciled
        $reconOp2 = $trfService->reconcile($this->admin, $transfer->fresh(), [
            [
                'inventory_transfer_item_id' => $itemTom->id,
                'disposition_type' => InventoryDispositionType::Returned->value,
                'quantity' => '0.500',
                'reason' => 'Returned pack',
                'confirm_physical_return' => true,
            ],
            [
                'inventory_transfer_item_id' => $itemTom->id,
                'disposition_type' => InventoryDispositionType::Damaged->value,
                'quantity' => '0.500',
                'reason' => 'Crushed in transit',
            ],
        ], 'key-recon-2');

        $this->assertSame(InventoryTransferStatus::Reconciled, $reconOp2->resulting_status);
        $itemTom->refresh();
        $this->assertSame('18.000', $itemTom->received_quantity);
        $this->assertSame('0.500', $itemTom->returned_quantity);
        $this->assertSame('1.000', $itemTom->lost_quantity);
        $this->assertSame('0.500', $itemTom->damaged_quantity);
        $this->assertSame('0.000', $itemTom->unresolvedInTransitQuantity());

        // Source had 30.000 after dispatch + 0.500 returned = 30.500 (lost & damaged never credited)
        $this->assertSame('30.500', StoreInventory::where('local_store_id', $this->storeA->id)->where('product_id', $this->tomatoKg->id)->value('quantity_on_hand'));
        // Destination has 18.000 only
        $this->assertSame('18.000', StoreInventory::where('local_store_id', $this->storeB->id)->where('product_id', $this->tomatoKg->id)->value('quantity_on_hand'));
        // 3 reconciliation records preserved (1 lost, 1 returned, 1 damaged)
        $this->assertSame(3, InventoryTransferReconciliation::where('inventory_transfer_id', $transfer->id)->count());

        // Composite FK rejects reconciliation row referencing item from a different transfer
        $otherTransfer = $trfService->requestTransfer($this->admin, $this->storeA, $this->storeB, [
            ['product_id' => $this->corianderBunch->id, 'quantity' => '5'],
        ]);
        try {
            DB::table('inventory_transfer_reconciliations')->insert([
                'operation_id' => $reconOp2->id,
                'inventory_transfer_id' => $transfer->id,
                'inventory_transfer_item_id' => $otherTransfer->items->first()->id,
                'disposition_type' => 'lost',
                'quantity' => '1.000',
                'reason' => 'Cross transfer tamper',
                'physical_return_confirmed' => false,
                'created_at' => now(),
            ]);
            $this->fail('Expected QueryException for cross-transfer item FK.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_role_and_store_isolation_including_packing_staff_null_store_denial(): void
    {
        $lsmA = app(StoreStaffService::class)->create($this->admin, $this->storeA, [
            'name' => 'LSM A',
            'email' => 'lsma_inv@naatibasket.test',
            'mobile_number' => '9988776601',
            'password' => 'SecretPass123!',
        ]);

        // Packing staff assigned to Store A
        $packerA = User::factory()->create(['account_status' => AccountStatus::Active]);
        $packerA->assignRole(AdminRole::PackingStaff->value);
        StaffProfile::create([
            'user_id' => $packerA->id,
            'employee_code' => 'NB-PKR-01',
            'designation' => 'Packer',
            'department' => 'Fulfillment',
            'assigned_store_id' => $this->storeA->id,
        ]);

        // Packing staff with NULL assigned_store_id MUST be denied all inventory access
        $packerUnassigned = User::factory()->create(['account_status' => AccountStatus::Active]);
        $packerUnassigned->assignRole(AdminRole::PackingStaff->value);
        StaffProfile::create([
            'user_id' => $packerUnassigned->id,
            'employee_code' => 'NB-PKR-02',
            'designation' => 'Packer',
            'department' => 'Fulfillment',
            'assigned_store_id' => null,
        ]);

        // SuperAdmin & Admin: unrestricted
        $this->actingAs($this->superAdmin)->get(route('admin.inventory.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.inventory.store', $this->storeB))->assertOk();

        // OrderManager: read-only
        $this->actingAs($this->orderManager)->get(route('admin.inventory.index'))->assertOk();
        $this->assertFalse(Gate::forUser($this->orderManager)->allows('adjustStore', [StoreInventory::class, $this->storeA]));

        // LocalStoreManager A: allowed Store A, forbidden Store B
        $this->actingAs($lsmA)->get(route('admin.inventory.store', $this->storeA))->assertOk();
        $this->actingAs($lsmA)->get(route('admin.inventory.store', $this->storeB))->assertForbidden();

        // PackingStaff A: read-only Store A, forbidden Store B and adjust
        $this->actingAs($packerA)->get(route('admin.inventory.store', $this->storeA))->assertOk();
        $this->actingAs($packerA)->get(route('admin.inventory.store', $this->storeB))->assertForbidden();
        $this->assertFalse(Gate::forUser($packerA)->allows('adjustStore', [StoreInventory::class, $this->storeA]));

        // PackingStaff with NULL assigned_store_id: strictly denied
        $this->actingAs($packerUnassigned)->get(route('admin.inventory.index'))->assertForbidden();
        $this->actingAs($packerUnassigned)->get(route('admin.inventory.store', $this->storeA))->assertForbidden();

        // Customer: forbidden
        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $customer->assignRole(CustomerRole::Customer->value);
        $this->actingAs($customer)->get(route('admin.inventory.index'))->assertForbidden();
    }

    public function test_operation_type_consistency_between_receipts_and_reconciliations(): void
    {
        $invService = app(InventoryService::class);
        $trfService = app(InventoryTransferService::class);

        $invService->adjustStock($this->admin, $this->storeA, $this->tomatoKg, InventoryMovementType::OpeningStock->value, '30.000', 'Initial');

        $transfer = $trfService->requestTransfer($this->admin, $this->storeA, $this->storeB, [
            ['product_id' => $this->tomatoKg->id, 'quantity' => '10.000'],
        ]);
        $transfer = $trfService->approve($this->admin, $transfer);
        $transfer = $trfService->dispatch($this->admin, $transfer);
        $item = $transfer->items->first();

        // Attempting reconciliation before any receipt (while status is dispatched) is rejected
        try {
            $trfService->reconcile($this->admin, $transfer, [[
                'inventory_transfer_item_id' => $item->id,
                'disposition_type' => InventoryDispositionType::Lost->value,
                'quantity' => '2.000',
                'reason' => 'Premature reconcile',
            ]], 'op-type-premature');
            $this->fail('Expected ValidationException when reconciling dispatched transfer.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Valid incremental receipt creates receipt operation and receipt child only
        $recOp = $trfService->receive($this->admin, $transfer, [
            ['inventory_transfer_item_id' => $item->id, 'quantity' => '8.000'],
        ], 'op-type-rec-1');
        $this->assertSame(InventoryOperationType::Receipt, $recOp->operation_type);
        $this->assertSame(1, InventoryTransferReceipt::where('operation_id', $recOp->id)->count());
        $this->assertSame(0, InventoryTransferReconciliation::where('operation_id', $recOp->id)->count());

        // Invalid disposition type on reconcile is rejected without creating any operation or reconciliation row
        $opCountBeforeInvalid = InventoryTransferOperation::count();
        try {
            $trfService->reconcile($this->admin, $transfer->fresh(), [[
                'inventory_transfer_item_id' => $item->id,
                'disposition_type' => 'receipt',
                'quantity' => '2.000',
                'reason' => 'Invalid type',
            ]], 'op-type-invalid-disp');
            $this->fail('Expected ValidationException for invalid disposition type.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dispositions.0.disposition_type', $e->errors());
        }
        $this->assertSame($opCountBeforeInvalid, InventoryTransferOperation::count());

        // Valid reconciliation creates reconciliation operation and reconciliation child only
        $reconOp = $trfService->reconcile($this->admin, $transfer->fresh(), [[
            'inventory_transfer_item_id' => $item->id,
            'disposition_type' => InventoryDispositionType::Lost->value,
            'quantity' => '2.000',
            'reason' => 'Confirmed lost',
        ]], 'op-type-recon-1');
        $this->assertSame(InventoryOperationType::Reconciliation, $reconOp->operation_type);
        $this->assertSame(1, InventoryTransferReconciliation::where('operation_id', $reconOp->id)->count());
        $this->assertSame(0, InventoryTransferReceipt::where('operation_id', $reconOp->id)->count());

        // Every receipt row points strictly to a receipt operation; every reconciliation row points strictly to a reconciliation operation
        $this->assertSame(
            0,
            InventoryTransferReceipt::query()
                ->whereHas('operation', static fn ($q) => $q->where('operation_type', '!=', InventoryOperationType::Receipt->value))
                ->count()
        );
        $this->assertSame(
            0,
            InventoryTransferReconciliation::query()
                ->whereHas('operation', static fn ($q) => $q->where('operation_type', '!=', InventoryOperationType::Reconciliation->value))
                ->count()
        );
    }

    public function test_inventory_adjustment_modal_refinement_and_product_catalogue_separation(): void
    {
        // 1. Stock In (+) with predefined reason + notes and threshold
        Livewire::actingAs($this->admin)
            ->test(InventoryIndex::class)
            ->call('openAdjustModal', $this->storeA->id, $this->tomatoKg->id)
            ->set('adjust_movement_type', InventoryMovementType::StockIn->value)
            ->set('adjust_quantity', '20.000')
            ->set('adjust_reason_preset', 'Supplier Delivery')
            ->set('adjust_notes', 'Morning farm crate')
            ->set('adjust_threshold', '5.000')
            ->call('saveAdjustment')
            ->assertHasNoErrors();

        $inv = StoreInventory::where('local_store_id', $this->storeA->id)->where('product_id', $this->tomatoKg->id)->firstOrFail();
        $this->assertSame('20.000', $inv->quantity_on_hand);
        $this->assertSame('5.000', $inv->low_stock_threshold);

        $latestMovement = InventoryMovement::query()->latest('id')->firstOrFail();
        $this->assertSame(InventoryMovementType::StockIn, $latestMovement->movement_type);
        $this->assertSame('Supplier Delivery — Morning farm crate', $latestMovement->reason);

        // 2. Modal prefills current threshold and allows independent threshold update WITHOUT changing physical stock or creating a movement
        $movementCountBeforeThreshold = InventoryMovement::count();
        Livewire::actingAs($this->admin)
            ->test(InventoryIndex::class)
            ->call('openAdjustModal', $this->storeA->id, $this->tomatoKg->id)
            ->assertSet('adjust_threshold', '5')
            ->set('adjust_quantity', '')
            ->set('adjust_threshold', '8.500')
            ->call('saveAdjustment')
            ->assertHasNoErrors();

        $inv->refresh();
        $this->assertSame('20.000', $inv->quantity_on_hand);
        $this->assertSame('8.500', $inv->low_stock_threshold);
        $this->assertSame($movementCountBeforeThreshold, InventoryMovement::count());
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'inventory.settings_updated', 'subject_id' => $inv->id]);

        // 3. Negative threshold rejected; 'Other' requires explanatory notes; Stock Out (-) works
        Livewire::actingAs($this->admin)
            ->test(InventoryIndex::class)
            ->call('openAdjustModal', $this->storeA->id, $this->tomatoKg->id)
            ->set('adjust_threshold', '-1')
            ->call('saveAdjustment')
            ->assertHasErrors(['adjust_threshold']);

        Livewire::actingAs($this->admin)
            ->test(InventoryIndex::class)
            ->call('openAdjustModal', $this->storeA->id, $this->tomatoKg->id)
            ->set('adjust_movement_type', InventoryMovementType::ManualDeduction->value)
            ->set('adjust_quantity', '3.000')
            ->set('adjust_reason_preset', 'Other')
            ->set('adjust_notes', '')
            ->call('saveAdjustment')
            ->assertHasErrors(['adjust_notes']);

        Livewire::actingAs($this->admin)
            ->test(InventoryIndex::class)
            ->call('openAdjustModal', $this->storeA->id, $this->tomatoKg->id)
            ->set('adjust_movement_type', InventoryMovementType::ManualDeduction->value)
            ->set('adjust_quantity', '3.000')
            ->set('adjust_reason_preset', 'Wastage')
            ->call('saveAdjustment')
            ->assertHasNoErrors();

        $this->assertSame('17.000', $inv->fresh()->quantity_on_hand);

        // 4. OrderManager (read-only) cannot save adjustments or thresholds
        Livewire::actingAs($this->orderManager)
            ->test(InventoryIndex::class)
            ->call('openAdjustModal', $this->storeA->id, $this->tomatoKg->id)
            ->set('adjust_threshold', '12.000')
            ->call('saveAdjustment')
            ->assertForbidden();

        // 5. Product Catalogue toggleLive does NOT alter inventory quantities
        $movementsBeforeToggle = InventoryMovement::count();
        Livewire::actingAs($this->admin)
            ->test(ProductsIndex::class)
            ->call('toggleLive', $this->tomatoKg->id);

        $this->assertFalse($this->tomatoKg->fresh()->is_active);
        $this->assertSame('17.000', $inv->fresh()->quantity_on_hand);
        $this->assertSame($movementsBeforeToggle, InventoryMovement::count());
    }
}
