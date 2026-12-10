<?php

namespace App\Livewire\AgronomistPortal;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Models\ProductVerification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class AssignedProducts extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public function mount(): void
    {
        Gate::authorize('agronomist.view-assigned');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        /** @var Agronomist $agronomist */
        $agronomist = auth()->user()->agronomistProfile()->firstOrFail();

        $query = ProductVerification::query()
            ->with(['product.category', 'assignedBy'])
            ->where('agronomist_id', $agronomist->id)
            ->where('is_current', true)
            ->orderByDesc('id');

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->whereHas('product', static fn ($pq) => $pq->where('name', 'like', $term)->orWhere('sku', 'like', $term));
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.agronomist-portal.assigned-products', [
            'verifications' => $query->paginate(15),
            'statusOptions' => [
                ProductVerificationStatus::Assigned->value => ProductVerificationStatus::Assigned->label(),
                ProductVerificationStatus::InReview->value => ProductVerificationStatus::InReview->label(),
                ProductVerificationStatus::ReturnedByAdmin->value => ProductVerificationStatus::ReturnedByAdmin->label(),
                ProductVerificationStatus::SubmittedVerified->value => ProductVerificationStatus::SubmittedVerified->label(),
                ProductVerificationStatus::SubmittedNeedsReview->value => ProductVerificationStatus::SubmittedNeedsReview->label(),
                ProductVerificationStatus::ApprovedByAdmin->value => ProductVerificationStatus::ApprovedByAdmin->label(),
                ProductVerificationStatus::RejectedByAdmin->value => ProductVerificationStatus::RejectedByAdmin->label(),
            ],
        ])->layout('layouts.admin', [
            'title' => 'Assigned Products',
            'breadcrumbs' => [
                ['label' => 'Agronomist Portal', 'url' => route('agronomist.dashboard')],
                ['label' => 'Assigned Products'],
            ],
        ]);
    }
}
