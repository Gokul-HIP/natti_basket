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

    public string $portalEmail = '';

    public string $portalMobileNumber = '';

    public string $portalPassword = '';

    public ?string $oneTimeSetupUrl = null;

    public function mount(Agronomist $agronomist): void
    {
        Gate::authorize('view', $agronomist);
        $this->agronomist = $agronomist->load(['user', 'verifications.product', 'createdBy', 'updatedBy']);
    }

    public function toggleStatus(AgronomistService $service): void
    {
        $this->agronomist = $service->toggleStatus(auth()->user(), $this->agronomist)
            ->load(['user', 'verifications.product', 'createdBy', 'updatedBy']);

        $this->dispatch(
            'naati-toast',
            type: $this->agronomist->is_active ? 'success' : 'warning',
            title: 'Agronomist Status Updated',
            message: "{$this->agronomist->name} is now ".($this->agronomist->is_active ? 'Active' : 'Inactive').'.',
        );
    }

    public function openCreatePortalModal(): void
    {
        Gate::authorize('manageAccount', $this->agronomist);
        $this->resetValidation();
        $this->portalEmail = '';
        $this->portalMobileNumber = '';
        $this->portalPassword = '';
        $this->dispatch('open-modal', name: 'create-portal-account-modal');
    }

    public function createPortalAccount(AgronomistService $service): void
    {
        Gate::authorize('manageAccount', $this->agronomist);

        $validated = $this->validate([
            'portalEmail' => ['required', 'email', 'max:255'],
            'portalMobileNumber' => ['nullable', 'string', 'max:30'],
            'portalPassword' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);

        $result = $service->createPortalAccount(
            auth()->user(),
            $this->agronomist,
            $validated['portalEmail'],
            $validated['portalPassword'] !== '' ? $validated['portalPassword'] : null,
            $validated['portalMobileNumber'] !== '' ? $validated['portalMobileNumber'] : null,
        );

        $this->agronomist = $result['agronomist']->load(['user', 'verifications.product', 'createdBy', 'updatedBy']);
        $this->oneTimeSetupUrl = $result['setup_url'];
        $this->portalPassword = '';
        $this->dispatch('close-modal', name: 'create-portal-account-modal');

        $this->dispatch(
            'naati-toast',
            type: 'success',
            title: 'Portal Account Created',
            message: "Portal login account created for {$this->agronomist->name}.",
        );
    }

    public function togglePortalAccess(AgronomistService $service): void
    {
        Gate::authorize('manageAccount', $this->agronomist);

        $targetEnabled = ! $this->agronomist->portal_access_enabled;
        $this->agronomist = $service->setPortalAccess(auth()->user(), $this->agronomist, $targetEnabled)
            ->load(['user', 'verifications.product', 'createdBy', 'updatedBy']);

        $this->dispatch(
            'naati-toast',
            type: $targetEnabled ? 'success' : 'warning',
            title: 'Portal Access Updated',
            message: 'Agronomist portal access is now '.($targetEnabled ? 'Enabled' : 'Suspended').'.',
        );
    }

    public function initiatePasswordReset(AgronomistService $service): void
    {
        Gate::authorize('manageAccount', $this->agronomist);

        $result = $service->initiatePasswordReset(auth()->user(), $this->agronomist);
        $this->oneTimeSetupUrl = $result['setup_url'];

        $this->dispatch(
            'naati-toast',
            type: 'info',
            title: 'Password Reset Link Generated',
            message: 'Share the one-time password setup link securely with the agronomist.',
        );
    }

    public function dismissSetupUrl(): void
    {
        $this->oneTimeSetupUrl = null;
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
