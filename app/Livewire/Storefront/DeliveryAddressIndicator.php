<?php

namespace App\Livewire\Storefront;

use App\Services\CustomerPortalService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class DeliveryAddressIndicator extends Component
{
    public bool $hasDefault = false;

    public string $area = '';

    public string $pin = '';

    public function mount(?CustomerPortalService $portal = null): void
    {
        $this->refreshFromDatabase($portal);
    }

    #[On('delivery-address-updated')]
    public function onDeliveryAddressUpdated(
        bool $hasDefault = false,
        string $area = '',
        string $pin = '',
    ): void {
        $this->hasDefault = $hasDefault;
        $this->area = $area;
        $this->pin = $pin;
    }

    public function refreshFromDatabase(?CustomerPortalService $portal = null): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->hasDefault = false;
            $this->area = '';
            $this->pin = '';

            return;
        }

        try {
            $portal ??= app(CustomerPortalService::class);
            $default = $portal->listOwnAddresses($user)
                ->first(static fn ($address): bool => $address->is_default && $address->is_active);
        } catch (Throwable) {
            $default = null;
        }

        $this->hasDefault = $default !== null;
        $this->area = (string) ($default?->area ?? '');
        $this->pin = (string) ($default?->pincode ?? '');
    }

    public function render(): View
    {
        return view('livewire.storefront.delivery-address-indicator');
    }
}
