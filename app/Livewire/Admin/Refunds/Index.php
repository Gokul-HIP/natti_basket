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

    public string $search = '';

    public ?int $inspectingRefundId = null;

    public string $rejectReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('refunds.view'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function inspectRefund(int $refundId): void
    {
        $this->inspectingRefundId = $refundId;
        $this->rejectReason = '';
    }

    public function closeInspection(): void
    {
        $this->inspectingRefundId = null;
        $this->rejectReason = '';
    }

    public function approveAndProcess(int $refundId, OrderRefundService $refundService): void
    {
        $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
        $refundService->approveAndProcessRefund(auth()->user(), $refund);
        $this->dispatch('naati-toast', type: 'success', title: 'Refund Processed', message: "Refund {$refund->refund_reference} processed.");
    }

    public function rejectRefund(int $refundId, OrderRefundService $refundService): void
    {
        $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
        $refundService->rejectRefund(auth()->user(), $refund, $this->rejectReason ?: 'Rejected by Accounts Staff');
        $this->rejectReason = '';
        $this->dispatch('naati-toast', type: 'warning', title: 'Refund Rejected', message: "Refund {$refund->refund_reference} rejected.");
    }

    public function reconcile(int $refundId, OrderRefundService $refundService): void
    {
        $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
        $refundService->reconcileUncertainRefund(auth()->user(), $refund);
        $this->dispatch('naati-toast', type: 'success', title: 'Refund Reconciled', message: "Refund {$refund->refund_reference} reconciled.");
    }

    public function render(): View
    {
        $query = OrderRefund::query()
            ->with(['order.customerProfile.user', 'payment', 'requestedByUser', 'approvedByUser', 'events'])
            ->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('refund_reference', 'like', $term)
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_code', 'like', $term));
            });
        }

        $inspectedRefund = $this->inspectingRefundId !== null
            ? OrderRefund::query()->with(['order.customerProfile.user', 'payment', 'events.actor'])->find($this->inspectingRefundId)
            : null;

        return view('livewire.admin.refunds.index', [
            'refunds' => $query->paginate(15),
            'statusOptions' => OrderRefundStatus::options(),
            'inspectedRefund' => $inspectedRefund,
            'summary' => [
                'pending_count' => OrderRefund::query()->where('status', OrderRefundStatus::Pending->value)->count(),
                'processed_paise' => (int) OrderRefund::query()->where('status', OrderRefundStatus::Processed->value)->sum('amount_paise'),
                'attention_count' => OrderRefund::query()->whereIn('status', [OrderRefundStatus::Failed->value, OrderRefundStatus::ReconciliationRequired->value])->count(),
            ],
        ])->layout('layouts.admin', [
            'title' => 'Refunds',
            'breadcrumbs' => [
                ['label' => 'Refunds'],
            ],
        ]);
    }
}
