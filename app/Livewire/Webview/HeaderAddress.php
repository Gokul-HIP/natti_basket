<?php

namespace App\Livewire\Webview;

use App\Http\Controllers\WhatsappOrderLinkController;
use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The delivery-address pill in the /w header. It resolves the selected address with exactly the same
 * rule as checkout (session selection validated against the customer's own active addresses, falling
 * back to the default) and re-renders whenever the selection changes.
 */
class HeaderAddress extends Component
{
    use InteractsWithWebview;

    /**
     * On checkout the pill opens the address sheet instead of navigating away.
     */
    public bool $opensSheet = false;

    /**
     * The header is also shown to visitors without a webview session, so never abort here.
     */
    public function bootInteractsWithWebview(): void {}

    #[On('webview-address-selected')]
    public function refreshSelection(): void
    {
        // Re-render only; the selection itself already lives in the session.
    }

    public function render(): View
    {
        $user = Auth::guard(WhatsappOrderLinkController::GUARD)->user();
        $address = null;

        if ($user instanceof User && $user->customerProfile !== null && $user->canAuthenticate()) {
            $address = $this->resolveSelectedAddress($user);
        }

        return view('webview.partials.header-address', [
            'hasUser' => $user instanceof User,
            'label' => $address !== null ? $this->pillLabel($address) : null,
        ]);
    }

    private function pillLabel(CustomerAddress $address): string
    {
        $place = trim((string) ($address->area ?: $address->city));
        $pincode = trim((string) $address->pincode);

        return collect([$place, $pincode])->filter()->implode(' · ');
    }
}
