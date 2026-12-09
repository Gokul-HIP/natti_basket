<?php

namespace App\Livewire\Admin\Refunds;

use App\Enums\OrderRefundStatus;
use App\Models\OrderRefund;
use App\Services\OrderRefundService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $status = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('refunds.view'), 403);
    }

    public function approveAndProcess(int $refundId, OrderRefundService $refundService): void
    {
        $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
        $refundService->approveAndProcessRefund(auth()->user(), $refund);
        session()->flash('status', "Refund {$refund->refund_reference} processed.");
    }

    public function reconcile(int $refundId, OrderRefundService $refundService): void
    {
        $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
        $refundService->reconcileUncertainRefund(auth()->user(), $refund);
        session()->flash('status', "Refund {$refund->refund_reference} reconciled.");
    }

    public function render(): View
    {
        $query = OrderRefund::query()
            ->with(['order.customerProfile.user', 'payment', 'requestedByUser', 'approvedByUser'])
            ->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.refunds.index', [
            'refunds' => $query->paginate(15),
            'statusOptions' => OrderRefundStatus::options(),
        ])->layout('layouts.admin', [
            'title' => 'Refunds',
            'breadcrumbs' => [
                ['label' => 'Refunds'],
            ],
        ]);
    }
}
