<?php

namespace App\Livewire\Admin\Payments;

use App\Enums\OrderPaymentRecordStatus;
use App\Models\OrderPayment;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $status = '';

    public string $search = '';

    public ?int $inspectingPaymentId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('payments.view'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function inspectPayment(int $paymentId): void
    {
        $this->inspectingPaymentId = $paymentId;
    }

    public function closeInspection(): void
    {
        $this->inspectingPaymentId = null;
    }

    public function render(): View
    {
        $query = OrderPayment::query()
            ->with(['order.customerProfile.user', 'order.refunds', 'events'])
            ->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('payment_reference', 'like', $term)
                    ->orWhere('gateway_payment_id', 'like', $term)
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_code', 'like', $term));
            });
        }

        $inspectedPayment = $this->inspectingPaymentId !== null
            ? OrderPayment::query()->with(['order', 'events.actor'])->find($this->inspectingPaymentId)
            : null;

        return view('livewire.admin.payments.index', [
            'payments' => $query->paginate(15),
            'statusOptions' => OrderPaymentRecordStatus::options(),
            'inspectedPayment' => $inspectedPayment,
            'summary' => [
                'captured_paise' => (int) OrderPayment::query()->where('status', OrderPaymentRecordStatus::Paid->value)->sum('captured_amount_paise'),
                'paid_count' => OrderPayment::query()->where('status', OrderPaymentRecordStatus::Paid->value)->count(),
                'pending_or_failed' => OrderPayment::query()->whereIn('status', [OrderPaymentRecordStatus::Pending->value, OrderPaymentRecordStatus::Failed->value, OrderPaymentRecordStatus::Initiated->value])->count(),
                'reconciliation_count' => OrderPayment::query()->where('status', OrderPaymentRecordStatus::ReconciliationRequired->value)->count(),
            ],
        ])->layout('layouts.admin', [
            'title' => 'Payments',
            'breadcrumbs' => [
                ['label' => 'Payments'],
            ],
        ]);
    }
}
