<?php

namespace App\Livewire\Admin\Inventory;

use App\Enums\InventoryTransferStatus;
use App\Models\InventoryTransfer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Transfers extends Component
{
    use WithPagination;

    public string $statusFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', InventoryTransfer::class);
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = auth()->user();

        $query = InventoryTransfer::query()
            ->visibleTo($actor)
            ->with(['fromStore', 'toStore', 'requester', 'items']);

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.admin.inventory.transfers', [
            'transfers' => $query->orderByDesc('id')->paginate(15),
            'statusOptions' => InventoryTransferStatus::options(),
        ])->layout('layouts.admin', [
            'title' => 'Inter-Store Transfers',
            'breadcrumbs' => [
                ['label' => 'Inventory', 'url' => route('admin.inventory.index')],
                ['label' => 'Transfers'],
            ],
        ]);
    }
}
