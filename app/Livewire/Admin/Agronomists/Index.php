<?php

namespace App\Livewire\Admin\Agronomists;

use App\Models\Agronomist;
use App\Services\AgronomistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Agronomist::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $agronomistId, AgronomistService $service): void
    {
        $agronomist = Agronomist::query()->findOrFail($agronomistId);
        $updated = $service->toggleStatus(auth()->user(), $agronomist);

        $this->dispatch(
            'naati-toast',
            type: $updated->is_active ? 'success' : 'warning',
            title: 'Agronomist Status Updated',
            message: "{$updated->name} is now ".($updated->is_active ? 'Active' : 'Inactive').'.',
        );
    }

    public function render(): View
    {
        $query = Agronomist::query()
            ->withCount('currentVerifiedProducts')
            ->orderByDesc('id');

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('name', 'like', $term)
                    ->orWhere('agronomist_code', 'like', $term)
                    ->orWhere('qualification', 'like', $term);
            });
        }

        if ($this->status === 'active') {
            $query->where('is_active', true);
        } elseif ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        return view('livewire.admin.agronomists.index', [
            'agronomists' => $query->paginate(15),
        ])->layout('layouts.admin', [
            'title' => 'Agronomists',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Agronomists'],
            ],
        ]);
    }
}
