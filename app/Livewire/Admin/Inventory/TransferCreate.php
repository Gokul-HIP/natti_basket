<?php

namespace App\Livewire\Admin\Inventory;

use App\Models\InventoryTransfer;
use App\Models\LocalStore;
use App\Models\Product;
use App\Services\InventoryTransferService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class TransferCreate extends Component
{
    public string $from_store_id = '';

    public string $to_store_id = '';

    public string $notes = '';

    /** @var list<array{product_id: string, quantity: string}> */
    public array $items = [
        ['product_id' => '', 'quantity' => ''],
    ];

    public function mount(): void
    {
        Gate::authorize('create', [InventoryTransfer::class, null]);

        $assignedStoreId = auth()->user()->staffProfile?->assigned_store_id;
        if ($assignedStoreId !== null && ! auth()->user()->isSuperAdmin()) {
            $this->from_store_id = (string) $assignedStoreId;
        }
    }

    public function addLine(): void
    {
        $this->items[] = ['product_id' => '', 'quantity' => ''];
    }

    public function removeLine(int $index): void
    {
        if (count($this->items) <= 1) {
            return;
        }

        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function submit(InventoryTransferService $service): void
    {
        $this->resetValidation();

        $fromStore = LocalStore::query()->find((int) $this->from_store_id);
        $toStore = LocalStore::query()->find((int) $this->to_store_id);

        if ($fromStore === null) {
            $this->addError('from_store_id', 'Select a valid source store.');

            return;
        }

        if ($toStore === null) {
            $this->addError('to_store_id', 'Select a valid destination store.');

            return;
        }

        try {
            $transfer = $service->requestTransfer(
                actor: auth()->user(),
                fromStore: $fromStore,
                toStore: $toStore,
                items: $this->items,
                notes: $this->notes !== '' ? $this->notes : null,
            );

            $this->dispatch('naati-toast', type: 'success', title: 'Transfer Requested', message: "Transfer {$transfer->transfer_code} created.");
            $this->redirectRoute('admin.inventory.transfers.show', ['transfer' => $transfer->id], navigate: true);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0] ?? 'Validation failed.');
            }
        }
    }

    public function render(): View
    {
        $actor = auth()->user();

        return view('livewire.admin.inventory.transfer-create', [
            'fromStores' => LocalStore::query()->accessibleTo($actor)->active()->orderBy('name')->get(),
            'allStores' => LocalStore::query()->active()->orderBy('name')->get(),
            'products' => Product::query()->active()->orderBy('name')->get(),
        ])->layout('layouts.admin', [
            'title' => 'Request Stock Transfer',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => route('admin.inventory.index')],
                ['label' => 'Transfers', 'url' => route('admin.inventory.transfers')],
                ['label' => 'Request'],
            ],
        ]);
    }
}
