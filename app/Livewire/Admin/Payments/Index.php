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

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('payments.view'), 403);
    }

    public function render(): View
    {
        $query = OrderPayment::query()
            ->with(['order.customerProfile.user'])
            ->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.payments.index', [
            'payments' => $query->paginate(15),
            'statusOptions' => OrderPaymentRecordStatus::options(),
        ])->layout('layouts.admin', [
            'title' => 'Payments',
            'breadcrumbs' => [
                ['label' => 'Payments'],
            ],
        ]);
    }
}
