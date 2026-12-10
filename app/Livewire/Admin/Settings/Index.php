<?php

namespace App\Livewire\Admin\Settings;

use App\Services\SystemSettingService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Index extends Component
{
    public string $minimumOrderValueRupees = '300.00';

    public bool $maintenanceEnabled = false;

    public string $maintenanceMessage = '';

    public ?string $maintenanceUpdatedBy = null;

    public ?string $maintenanceUpdatedAt = null;

    public function mount(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.view'), 403);

        $this->minimumOrderValueRupees = number_format($settings->minimumOrderValuePaise() / 100, 2, '.', '');
        $state = $settings->maintenanceState();
        $this->maintenanceEnabled = $state['enabled'];
        $this->maintenanceMessage = $state['message'];
        $this->maintenanceUpdatedBy = $state['updated_by_name'];
        $this->maintenanceUpdatedAt = $state['updated_at'];
    }

    public function saveMinimumOrderValue(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);

        $this->validate([
            'minimumOrderValueRupees' => ['required', 'numeric', 'min:0'],
        ]);

        $paise = (int) round(((float) $this->minimumOrderValueRupees) * 100);
        $settings->updateMinimumOrderValuePaise(auth()->user(), $paise);
        $this->minimumOrderValueRupees = number_format($paise / 100, 2, '.', '');
        $this->dispatch('naati-toast', type: 'success', title: 'Settings Updated', message: 'Minimum Order Value updated.');
    }

    public function saveMaintenanceMode(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);

        $this->validate([
            'maintenanceMessage' => ['required', 'string', 'max:500'],
        ]);

        $settings->updateMaintenanceMode(auth()->user(), $this->maintenanceEnabled, $this->maintenanceMessage);
        $state = $settings->maintenanceState();
        $this->maintenanceUpdatedBy = $state['updated_by_name'];
        $this->maintenanceUpdatedAt = $state['updated_at'];
        $this->dispatch(
            'naati-toast',
            type: $this->maintenanceEnabled ? 'warning' : 'success',
            title: 'Maintenance Mode Updated',
            message: $this->maintenanceEnabled ? 'Maintenance mode enabled.' : 'Maintenance mode disabled.',
        );
    }

    public function render(): View
    {
        return view('livewire.admin.settings.index')->layout('layouts.admin', [
            'title' => 'System Settings',
            'breadcrumbs' => [
                ['label' => 'System Settings'],
            ],
        ]);
    }
}
