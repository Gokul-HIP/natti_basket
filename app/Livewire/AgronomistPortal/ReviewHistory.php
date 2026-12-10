<?php

namespace App\Livewire\AgronomistPortal;

use App\Models\Agronomist;
use App\Models\ProductVerification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class ReviewHistory extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('agronomist.view-history');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        /** @var Agronomist $agronomist */
        $agronomist = auth()->user()->agronomistProfile()->firstOrFail();

        $query = ProductVerification::query()
            ->with(['product', 'assignedBy', 'reviewedBy'])
            ->where('agronomist_id', $agronomist->id)
            ->orderByDesc('id');

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->whereHas('product', static fn ($pq) => $pq->where('name', 'like', $term)->orWhere('sku', 'like', $term));
        }

        return view('livewire.agronomist-portal.review-history', [
            'records' => $query->paginate(15),
        ])->layout('layouts.admin', [
            'title' => 'Review History',
            'breadcrumbs' => [
                ['label' => 'Agronomist Portal', 'url' => route('agronomist.dashboard')],
                ['label' => 'Review History'],
            ],
        ]);
    }
}
