<?php

namespace App\Livewire\Admin\Refunds;

use App\Enums\OrderRefundStatus;
use App\Models\OrderRefund;
use App\Services\OrderRefundService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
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
        $this->runRefundAction(function () use ($refundId, $refundService): void {
            $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
            $this->toastForOutcome($refundService->approveAndProcessRefund(auth()->user(), $refund));
        });
    }

    public function retryRefund(int $refundId, OrderRefundService $refundService): void
    {
        $this->runRefundAction(function () use ($refundId, $refundService): void {
            $refund = OrderRefund::query()->with('order')->findOrFail($refundId);

            if (! $refund->canBeRetried()) {
                throw ValidationException::withMessages(['refund' => 'Only failed refunds can be retried.']);
            }

            $this->toastForOutcome($refundService->approveAndProcessRefund(auth()->user(), $refund));
        });
    }

    public function rejectRefund(int $refundId, OrderRefundService $refundService): void
    {
        $this->runRefundAction(function () use ($refundId, $refundService): void {
            $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
            $refundService->rejectRefund(auth()->user(), $refund, $this->rejectReason ?: 'Rejected by Accounts Staff');
            $this->rejectReason = '';
            $this->dispatch('naati-toast', type: 'warning', title: 'Refund Rejected', message: "Refund {$refund->refund_reference} rejected.");
        });
    }

    public function reconcile(int $refundId, OrderRefundService $refundService): void
    {
        $this->runRefundAction(function () use ($refundId, $refundService): void {
            $refund = OrderRefund::query()->with('order')->findOrFail($refundId);
            $this->toastForOutcome($refundService->reconcileUncertainRefund(auth()->user(), $refund), 'Refund Reconciled');
        });
    }

    private function runRefundAction(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Action Failed',
                message: is_string($firstError) && $firstError !== '' ? $firstError : 'The refund action could not be completed.',
            );
        }
    }

    private function toastForOutcome(OrderRefund $refund, string $title = 'Refund Updated'): void
    {
        [$type, $message] = match ($refund->status) {
            OrderRefundStatus::Processed => ['success', "Refund {$refund->refund_reference} refunded."],
            OrderRefundStatus::Failed => ['error', "Refund {$refund->refund_reference} failed: ".($refund->failure_reason ?? 'gateway refused the refund.')],
            OrderRefundStatus::ReconciliationRequired => ['warning', "Refund {$refund->refund_reference} outcome is uncertain. Reconcile it with the gateway."],
            default => ['info', "Refund {$refund->refund_reference} is {$refund->status->label()}."],
        };

        $this->dispatch('naati-toast', type: $type, title: $title, message: $message);
    }

    public function render(): View
    {
        $query = OrderRefund::query()
            ->with(['order.customerProfile.user', 'payment', 'requestedByUser', 'approvedByUser'])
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
            ? OrderRefund::query()->with(['order.customerProfile.user', 'payment', 'requestedByUser', 'approvedByUser', 'events.actor'])->find($this->inspectingRefundId)
            : null;

        return view('livewire.admin.refunds.index', [
            'refunds' => $query->paginate(15),
            'statusOptions' => OrderRefundStatus::options(),
            'inspectedRefund' => $inspectedRefund,
            'summary' => [
                'pending_count' => OrderRefund::query()->where('status', OrderRefundStatus::Pending->value)->count(),
                'processed_paise' => (int) OrderRefund::query()->where('status', OrderRefundStatus::Processed->value)->sum('amount_paise'),
                'attention_count' => OrderRefund::query()->whereIn('status', [OrderRefundStatus::Failed->value, OrderRefundStatus::ReconciliationRequired->value, OrderRefundStatus::Processing->value])->count(),
            ],
        ])->layout('layouts.admin', [
            'title' => 'Refunds',
            'breadcrumbs' => [
                ['label' => 'Refunds'],
            ],
        ]);
    }
}
