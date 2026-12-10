<?php

namespace App\Livewire\Admin\Agronomists;

use App\Models\Agronomist;
use App\Services\AgronomistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Show extends Component
{
    public Agronomist $agronomist;

    public function mount(Agronomist $agronomist): void
    {
        Gate::authorize('view', $agronomist);
        $this->agronomist = $agronomist->load(['verifications.product', 'createdBy', 'updatedBy']);
    }

    public function toggleStatus(AgronomistService $service): void
    {
        $this->agronomist = $service->toggleStatus(auth()->user(), $this->agronomist)
            ->load(['verifications.product', 'createdBy', 'updatedBy']);

        $this->dispatch(
            'naati-toast',
            type: $this->agronomist->is_active ? 'success' : 'warning',
            title: 'Agronomist Status Updated',
            message: "{$this->agronomist->name} is now ".($this->agronomist->is_active ? 'Active' : 'Inactive').'.',
        );
    }

    public function render(): View
    {
        return view('livewire.admin.agronomists.show')->layout('layouts.admin', [
            'title' => $this->agronomist->name,
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Agronomists', 'url' => route('admin.agronomists.index')],
                ['label' => $this->agronomist->agronomist_code],
            ],
        ]);
    }
}
