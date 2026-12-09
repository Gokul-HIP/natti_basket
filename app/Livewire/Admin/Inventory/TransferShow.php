<?php

namespace App\Livewire\Admin\Inventory;

use App\Enums\InventoryDispositionType;
use App\Models\InventoryTransfer;
use App\Services\InventoryTransferService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class TransferShow extends Component
{
    public InventoryTransfer $transfer;

    public string $actionReason = '';

    /** @var array<int, string> */
    public array $receiveQuantities = [];

    public string $receiveIdempotencyKey = '';

    public string $receiveNotes = '';

    public string $reconcileItemId = '';

    public string $reconcileDisposition = 'lost';

    public string $reconcileQuantity = '';

    public string $reconcileReason = '';

    public bool $reconcileConfirmReturn = false;

    public string $reconcileIdempotencyKey = '';

    public function mount(InventoryTransfer $transfer): void
    {
        Gate::authorize('view', $transfer);
        $this->transfer = $transfer->load(['fromStore', 'toStore', 'items.product', 'operations.creator', 'receipts.item.product', 'reconciliations.item.product']);
        $this->refreshFormKeys();
    }

    private function refreshFormKeys(): void
    {
        $this->receiveIdempotencyKey = (string) Str::uuid();
        $this->reconcileIdempotencyKey = (string) Str::uuid();
        $this->receiveQuantities = [];
        foreach ($this->transfer->items as $item) {
            $this->receiveQuantities[$item->id] = '';
        }
    }

    public function approve(InventoryTransferService $service): void
    {
        try {
            $this->transfer = $service->approve(auth()->user(), $this->transfer);
            $this->dispatch('naati-toast', type: 'success', title: 'Transfer Approved', message: "{$this->transfer->transfer_code} approved.");
        } catch (ValidationException $e) {
            $this->addError('transferAction', collect($e->errors())->flatten()->first() ?? 'Cannot approve transfer.');
        }
    }

    public function reject(InventoryTransferService $service): void
    {
        try {
            $this->transfer = $service->reject(auth()->user(), $this->transfer, $this->actionReason);
            $this->actionReason = '';
            $this->dispatch('naati-toast', type: 'warning', title: 'Transfer Rejected', message: "{$this->transfer->transfer_code} rejected.");
        } catch (ValidationException $e) {
            $this->addError('actionReason', collect($e->errors())->flatten()->first() ?? 'Cannot reject transfer.');
        }
    }

    public function cancel(InventoryTransferService $service): void
    {
        try {
            $this->transfer = $service->cancel(auth()->user(), $this->transfer, $this->actionReason);
            $this->actionReason = '';
            $this->dispatch('naati-toast', type: 'warning', title: 'Transfer Cancelled', message: "{$this->transfer->transfer_code} cancelled.");
        } catch (ValidationException $e) {
            $this->addError('actionReason', collect($e->errors())->flatten()->first() ?? 'Cannot cancel transfer.');
        }
    }

    public function dispatchTransfer(InventoryTransferService $service): void
    {
        try {
            $this->transfer = $service->dispatch(auth()->user(), $this->transfer);
            $this->dispatch('naati-toast', type: 'info', title: 'Transfer Dispatched', message: "{$this->transfer->transfer_code} stock deducted into transit.");
        } catch (ValidationException $e) {
            $this->addError('transferAction', collect($e->errors())->flatten()->first() ?? 'Cannot dispatch transfer.');
        }
    }

    public function submitReceipt(InventoryTransferService $service): void
    {
        $this->resetValidation();
        $lines = [];
        foreach ($this->receiveQuantities as $itemId => $qty) {
            if (trim((string) $qty) !== '') {
                $lines[] = [
                    'inventory_transfer_item_id' => (int) $itemId,
                    'quantity' => $qty,
                ];
            }
        }

        try {
            $op = $service->receive(
                actor: auth()->user(),
                transfer: $this->transfer,
                itemReceipts: $lines,
                idempotencyKey: $this->receiveIdempotencyKey,
                notes: $this->receiveNotes !== '' ? $this->receiveNotes : null,
            );

            $this->transfer = $op->transfer;
            $this->receiveNotes = '';
            $this->refreshFormKeys();
            $this->dispatch('naati-toast', type: 'success', title: 'Receipt Recorded', message: "Status: {$this->transfer->status->label()}");
        } catch (ValidationException $e) {
            $this->addError('receiveForm', collect($e->errors())->flatten()->first() ?? 'Cannot record receipt.');
        }
    }

    public function submitReconciliation(InventoryTransferService $service): void
    {
        $this->resetValidation();

        try {
            $op = $service->reconcile(
                actor: auth()->user(),
                transfer: $this->transfer,
                dispositions: [[
                    'inventory_transfer_item_id' => (int) $this->reconcileItemId,
                    'disposition_type' => $this->reconcileDisposition,
                    'quantity' => $this->reconcileQuantity,
                    'reason' => $this->reconcileReason,
                    'confirm_physical_return' => $this->reconcileConfirmReturn,
                ]],
                idempotencyKey: $this->reconcileIdempotencyKey,
            );

            $this->transfer = $op->transfer;
            $this->reconcileQuantity = '';
            $this->reconcileReason = '';
            $this->reconcileConfirmReturn = false;
            $this->refreshFormKeys();
            $this->dispatch('naati-toast', type: 'success', title: 'Reconciliation Recorded', message: "Status: {$this->transfer->status->label()}");
        } catch (ValidationException $e) {
            $this->addError('reconcileForm', collect($e->errors())->flatten()->first() ?? 'Cannot record reconciliation.');
        }
    }

    public function render(): View
    {
        $transfer = $this->transfer->fresh([
            'fromStore',
            'toStore',
            'requester',
            'approver',
            'dispatcher',
            'receiver',
            'items.product',
            'operations.creator',
            'receipts.item.product',
            'receipts.receiver',
            'reconciliations.item.product',
            'reconciliations.reconciler',
        ]);

        return view('livewire.admin.inventory.transfer-show', [
            'transfer' => $transfer,
            'dispositionOptions' => InventoryDispositionType::options(),
        ])->layout('layouts.admin', [
            'title' => "Transfer {$transfer->transfer_code}",
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => route('admin.inventory.index')],
                ['label' => 'Transfers', 'url' => route('admin.inventory.transfers')],
                ['label' => $transfer->transfer_code],
            ],
        ]);
    }
}
